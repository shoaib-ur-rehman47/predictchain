<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\OrderPlaced;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an online order. The browser's cart is never trusted: the cart
 * is re-priced from the database, availability is re-checked line by
 * line, the delivery zone, minimum order and opening hours are validated
 * here, and the whole write happens in one transaction guarded by the
 * checkout idempotency key.
 *
 * There is no stock-quantity column in Slice 1 — availability at
 * checkout means the item and its variant are flagged available.
 */
final class OrderService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly PromoService $promos,
    ) {}

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0092')) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '92') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * @param  array<string, mixed>  $data  validated CheckoutRequest data
     */
    public function createOnlineOrder(array $data, ?User $user, CartService $cart): Order
    {
        $idempotencyKey = (string) $data['idempotency_key'];

        $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing->load('items');
        }

        $branch = Branch::query()->active()->findOrFail((int) $data['branch_id']);
        $fulfillment = FulfillmentType::from((string) $data['fulfillment']);
        $paymentMethod = PaymentMethod::from((string) $data['payment_method']);

        if ($fulfillment === FulfillmentType::Delivery && ! $branch->accepts_delivery) {
            throw ValidationException::withMessages(['fulfillment' => 'This branch does not deliver. Choose pickup instead.']);
        }
        if ($fulfillment === FulfillmentType::Pickup && ! $branch->accepts_pickup) {
            throw ValidationException::withMessages(['fulfillment' => 'This branch does not offer pickup.']);
        }

        $this->validateSchedule($branch, (string) ($data['scheduled_type'] ?? 'asap'), $data['scheduled_for'] ?? null);

        $lines = $cart->pricedLines();
        if ($lines === []) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty. Add something from the menu first.']);
        }

        $lat = isset($data['latitude']) && $data['latitude'] !== null ? (float) $data['latitude'] : null;
        $lng = isset($data['longitude']) && $data['longitude'] !== null ? (float) $data['longitude'] : null;
        $zone = null;
        $deliveryFee = $this->pricing->defaultDeliveryFeeMinor();
        $minimumOrder = $this->pricing->defaultMinimumOrderMinor();
        if ($fulfillment === FulfillmentType::Delivery) {
            if ($lat !== null && $lng !== null) {
                $zone = $this->findZoneFor($branch, $lat, $lng);
                if ($zone === null) {
                    throw ValidationException::withMessages(['address_line' => 'Sorry — we do not deliver to that spot yet. Try pickup, or pick a nearer address.']);
                }
                $deliveryFee = $zone->fee_minor;
                $minimumOrder = $zone->minimum_order_minor;
            }
            // Without coordinates we fall back to the branch default fee and
            // minimum; the branch confirms the zone when it accepts the order.
        }

        $phone = $this->normalizePhone((string) $data['customer_phone']);
        $customer = Customer::query()->where('phone', $phone)->first();
        if ($customer !== null && $customer->is_blocked) {
            throw ValidationException::withMessages(['customer_phone' => 'This number cannot place orders right now. Call the branch and we will sort it out.']);
        }

        $subtotal = $this->pricing->subtotal($lines);
        if ($fulfillment === FulfillmentType::Delivery && $subtotal < $minimumOrder) {
            throw ValidationException::withMessages(['cart' => 'Delivery needs a minimum order of '.$this->pricing->format($minimumOrder).'.']);
        }

        $promotion = null;
        if (! empty($data['promo_code'])) {
            $promotion = $this->promos->findValid((string) $data['promo_code'], $subtotal, $customer);
            if ($promotion === null) {
                throw ValidationException::withMessages(['promo_code' => 'That promo code is not valid for this order.']);
            }
        }

        $totals = $this->pricing->totals($lines, $branch, $promotion, $fulfillment->value, $deliveryFee);
        $status = $paymentMethod === PaymentMethod::CashOnDelivery ? OrderStatus::Received : OrderStatus::PendingPayment;
        $scheduledFor = ($data['scheduled_type'] ?? 'asap') === 'later' && ! empty($data['scheduled_for'])
            ? CarbonImmutable::parse((string) $data['scheduled_for'], config('predictchain.timezone'))
            : null;

        $order = DB::transaction(function () use ($data, $user, $lines, $branch, $fulfillment, $paymentMethod, $status, $totals, $promotion, $customer, $phone, $scheduledFor, $idempotencyKey): Order {
            if ($customer === null) {
                $customer = Customer::query()->create([
                    'user_id' => $user?->id,
                    'name' => (string) $data['customer_name'],
                    'phone' => $phone,
                    'email' => $data['customer_email'] ?? null,
                ]);
            }

            $order = $this->insertOrder(
                $data, $branch, $fulfillment, $status, $totals, $customer, $phone, $scheduledFor, $idempotencyKey
            );

            foreach ($lines as $line) {
                $orderItem = $order->items()->create([
                    'item_id' => $line['item']->id,
                    'combo_id' => null,
                    'item_variant_id' => $line['variant']?->id,
                    'name' => $line['item']->name.($line['variant'] !== null ? ' ('.$line['variant']->name.')' : ''),
                    'unit_price_minor' => $line['unit_price_minor'],
                    'quantity' => $line['qty'],
                    'line_total_minor' => $line['line_total_minor'],
                    'removed_ingredients' => $line['removed'] !== [] ? $line['removed'] : null,
                    'special_note' => $line['note'],
                ]);
                foreach ($line['addons'] as $addon) {
                    $orderItem->addons()->create([
                        'addon_id' => $addon->id,
                        'name' => $addon->name,
                        'price_minor' => $addon->price_minor,
                        'quantity' => 1,
                    ]);
                }
            }

            Payment::query()->create([
                'order_id' => $order->id,
                'method' => $paymentMethod,
                'gateway' => $this->gatewayFor($paymentMethod),
                'reference' => null,
                'status' => PaymentStatus::Pending,
                'amount_minor' => $totals['total_minor'],
                'currency' => (string) config('predictchain.currency', 'PKR'),
            ]);

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => $status->value,
                'changed_by' => $user?->id,
                'note' => 'Order placed online'.($scheduledFor !== null ? ' for '.$scheduledFor->format('d M Y, h:i A') : ''),
            ]);

            if ($promotion !== null) {
                $this->promos->recordRedemption($promotion, $order, $customer, $totals['discount_minor']);
            }

            return $order;
        });

        $cart->clear();
        OrderPlaced::dispatch($order->load('items'));

        return $order;
    }

    /** Cancels an online order when the phone matches and the kitchen has not started it. */
    public function cancelOnlineOrder(Order $order, string $phone, ?string $reason = null): bool
    {
        if ($this->normalizePhone($order->customer_phone ?? '') !== $this->normalizePhone($phone)) {
            return false;
        }
        if (! $order->isCancellable()) {
            return false;
        }

        // All status changes go through the state machine (Slice 1):
        // illegal transitions throw, history is written, and
        // OrderStatusChanged is dispatched after commit for Reverb.
        // The customer's reason (when given) becomes the cancel_reason
        // via the state machine's lifecycle stamping.
        $note = $reason !== null && trim($reason) !== ''
            ? trim($reason)
            : 'Cancelled by customer before preparation started';

        (new OrderStateMachine)->transition(
            $order,
            OrderStatus::Cancelled,
            null,
            $note,
        );

        return true;
    }

    /** Finds the delivery zone covering a point: polygon first, then branch radius. */
    public function findZoneFor(Branch $branch, float $lat, float $lng): ?DeliveryZone
    {
        $zones = $branch->deliveryZones()->active()->orderBy('fee_minor')->get();
        foreach ($zones as $zone) {
            if (is_array($zone->polygon) && $zone->polygon !== []) {
                if ($this->pointInPolygon($lat, $lng, $zone->polygon)) {
                    return $zone;
                }
            } elseif ($zone->radius_km !== null && $branch->latitude !== null && $branch->longitude !== null) {
                if ($this->haversineKm((float) $branch->latitude, (float) $branch->longitude, $lat, $lng) <= (float) $zone->radius_km) {
                    return $zone;
                }
            }
        }

        return null;
    }

    private function validateSchedule(Branch $branch, string $type, mixed $scheduledFor): void
    {
        $tz = (string) config('predictchain.timezone', 'Asia/Karachi');
        if ($type === 'asap') {
            if (! $branch->isOpenNow()) {
                throw ValidationException::withMessages(['branch_id' => 'This branch is closed right now. Schedule your order for later instead.']);
            }

            return;
        }

        if ($scheduledFor === null || $scheduledFor === '') {
            throw ValidationException::withMessages(['scheduled_for' => 'Pick a date and time for your scheduled order.']);
        }
        $when = CarbonImmutable::parse((string) $scheduledFor, $tz);
        $aheadDays = 3;
        if ($when->isPast() || $when->gt(now($tz)->addDays($aheadDays))) {
            throw ValidationException::withMessages(['scheduled_for' => 'Scheduled orders can be placed up to '.$aheadDays.' days ahead.']);
        }
        if (! $branch->isOpenNow($when)) {
            throw ValidationException::withMessages(['scheduled_for' => 'The branch is closed at that time. Pick a time inside opening hours.']);
        }
    }

    private function gatewayFor(PaymentMethod $method): string
    {
        return match ($method) {
            PaymentMethod::Card => 'stripe',
            PaymentMethod::JazzCash => 'jazzcash',
            PaymentMethod::Easypaisa => 'easypaisa',
            PaymentMethod::CashOnDelivery => 'cod',
            PaymentMethod::Cash => 'cash',
        };
    }

    /** @param  array<string, mixed>  $data */
    private function insertOrder(array $data, Branch $branch, FulfillmentType $fulfillment, OrderStatus $status, array $totals, Customer $customer, string $phone, ?CarbonImmutable $scheduledFor, string $idempotencyKey): Order
    {
        $attempts = 0;
        while (true) {
            $attempts++;
            try {
                return Order::query()->create([
                    'order_number' => $this->nextOrderNumber($attempts > 1),
                    'channel' => OrderChannel::Online,
                    'fulfillment' => $fulfillment,
                    'status' => $status,
                    'branch_id' => $branch->id,
                    'customer_id' => $customer->id,
                    'customer_name' => (string) $data['customer_name'],
                    'customer_phone' => $phone,
                    'delivery_address' => $fulfillment === FulfillmentType::Delivery
                        ? trim((string) ($data['address_line'] ?? '').', '.(string) ($data['area'] ?? '').', '.(string) ($data['city'] ?? ''), ', ')
                        : null,
                    'subtotal_minor' => $totals['subtotal_minor'],
                    'tax_minor' => $totals['tax_minor'],
                    'service_charge_minor' => $totals['service_charge_minor'],
                    'discount_minor' => $totals['discount_minor'],
                    'delivery_fee_minor' => $totals['delivery_fee_minor'],
                    'total_minor' => $totals['total_minor'],
                    'promo_code' => ! empty($data['promo_code']) ? mb_strtoupper(trim((string) $data['promo_code'])) : null,
                    'idempotency_key' => $idempotencyKey,
                    'scheduled_for' => $scheduledFor?->toDateTimeString(),
                    'special_note' => $data['special_note'] ?? null,
                ]);
            } catch (QueryException $e) {
                if ($attempts >= 3 || ! str_contains($e->getMessage(), 'order_number')) {
                    throw $e;
                }
            }
        }
    }

    private function nextOrderNumber(bool $withRandomSuffix): string
    {
        $today = now(config('predictchain.timezone'))->format('Ymd');
        $count = Order::query()->whereDate('created_at', now(config('predictchain.timezone'))->toDateString())->count() + 1;
        $suffix = str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        if ($withRandomSuffix) {
            $suffix .= '-'.random_int(10, 99);
        }

        return 'FB-'.$today.'-'.$suffix;
    }

    /** Ray-casting point-in-polygon. Polygon points are ['lat' => x, 'lng' => y] (or [lat, lng] pairs). */
    private function pointInPolygon(float $lat, float $lng, array $polygon): bool
    {
        $inside = false;
        $points = [];
        foreach ($polygon as $point) {
            $points[] = isset($point['lat'], $point['lng'])
                ? [(float) $point['lat'], (float) $point['lng']]
                : [(float) $point[0], (float) $point[1]];
        }
        $count = count($points);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $points[$i];
            [$xj, $yj] = $points[$j];
            if (($yi > $lng) !== ($yj > $lng) && $lat < ($xj - $xi) * ($lng - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earthRadiusKm * asin(min(1.0, sqrt($a)));
    }
}
