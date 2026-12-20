<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Addon;
use App\Models\Branch;
use App\Models\Combo;
use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * All on-site and phone order writes go through here. Prices are always
 * re-read from the database and recomputed server-side — a total sent by
 * the browser is never trusted. Money is integer minor units throughout.
 *
 * A "tab" is simply an order in status "open": hold = leave it open,
 * resume = load it back into the POS cart, merge = move its lines into
 * another open tab, split = move selected lines into a new open tab.
 */
final class PosService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly OrderStateMachine $stateMachine,
        private readonly ActivityLogService $activity,
        private readonly ShiftService $shifts,
    ) {}

    /**
     * @param  array<string, mixed>  $data  branch_id, channel, fulfillment, table_id?,
     *                                      customer_id?, customer_name?, customer_phone?, delivery_address?, special_note?,
     *                                      scheduled_for?, idempotency_key?, discount_percent?, lines[]
     * @param  array<int, array{item_id?:int, combo_id?:int, variant_id?:int, qty:int, addon_ids?:array, removed?:array, note?:string}>  $data['lines']
     */
    public function createOrder(array $data, ?User $salesperson = null): Order
    {
        if (! empty($data['idempotency_key'])) {
            $existing = Order::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $branch = Branch::query()->findOrFail((int) $data['branch_id']);
        $channel = OrderChannel::from((string) $data['channel']);
        $fulfillment = FulfillmentType::from((string) ($data['fulfillment'] ?? 'dine_in'));
        $lines = $data['lines'] ?? [];
        if ($lines === []) {
            throw new InvalidArgumentException('An order needs at least one item.');
        }

        return DB::transaction(function () use ($data, $salesperson, $branch, $channel, $fulfillment, $lines): Order {
            $priced = $this->priceLines($lines, $branch);
            $deliveryFee = $fulfillment === FulfillmentType::Delivery
                ? $this->pricing->defaultDeliveryFeeMinor()
                : 0;
            $totals = $this->pricing->totals($priced, $branch, null, $fulfillment->value, $deliveryFee);

            $order = Order::create([
                'order_number' => $this->generateOrderNumber(),
                'channel' => $channel,
                'fulfillment' => $fulfillment,
                'status' => $channel === OrderChannel::Counter || $channel === OrderChannel::DineIn || $channel === OrderChannel::Takeaway
                    ? OrderStatus::Open
                    : OrderStatus::Received,
                'branch_id' => $branch->id,
                'customer_id' => $data['customer_id'] ?? null,
                'table_id' => $data['table_id'] ?? null,
                'salesperson_id' => $salesperson?->id,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => isset($data['customer_phone']) ? Customer::normalizePhone((string) $data['customer_phone']) : null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'token_number' => $channel === OrderChannel::Counter ? $this->nextTokenNumber($branch) : null,
                'subtotal_minor' => $totals['subtotal_minor'],
                'tax_minor' => $totals['tax_minor'],
                'service_charge_minor' => $totals['service_charge_minor'],
                'discount_minor' => $totals['discount_minor'],
                'delivery_fee_minor' => $totals['delivery_fee_minor'],
                'total_minor' => $totals['total_minor'],
                'promo_code' => $data['promo_code'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'scheduled_for' => $data['scheduled_for'] ?? null,
                'special_note' => $data['special_note'] ?? null,
            ]);

            foreach ($priced as $line) {
                $orderItem = $order->items()->create([
                    'item_id' => $line['item_id'],
                    'combo_id' => $line['combo_id'],
                    'item_variant_id' => $line['variant_id'],
                    'name' => $line['name'],
                    'unit_price_minor' => $line['unit_price_minor'],
                    'quantity' => $line['qty'],
                    'line_total_minor' => $line['line_total_minor'],
                    'removed_ingredients' => $line['removed'] ?: null,
                    'special_note' => $line['note'],
                ]);
                foreach ($line['addons'] as $addonLine) {
                    $orderItem->addons()->create([
                        'addon_id' => $addonLine['addon']->id,
                        'name' => $addonLine['addon']->name,
                        'price_minor' => $addonLine['addon']->price_minor,
                        'quantity' => $addonLine['qty'],
                    ]);
                }
            }

            return $order->fresh(['items.addons']);
        });
    }

    /**
     * Re-price raw cart lines from the database. Throws when an item,
     * variant, combo or add-on is missing or unavailable — the caller
     * turns that into a validation error, never a half-priced order.
     *
     * @return array<int, array{item_id:?int, combo_id:?int, variant_id:?int, name:string, unit_price_minor:int, qty:int, line_total_minor:int, removed:array, note:?string, addons:array<int, array{addon:Addon, qty:int}>}>
     */
    public function priceLines(array $lines, Branch $branch): array
    {
        $priced = [];
        foreach ($lines as $line) {
            $qty = max(1, min(20, (int) ($line['qty'] ?? 1)));
            $addonLines = $this->resolveAddons($line['addon_ids'] ?? []);

            if (! empty($line['combo_id'])) {
                $combo = Combo::query()->find((int) $line['combo_id']);
                if ($combo === null || ! $combo->isLive()) {
                    throw new InvalidArgumentException('That combo is no longer available.');
                }
                $unit = $combo->price_minor;
                $priced[] = [
                    'item_id' => null, 'combo_id' => $combo->id, 'variant_id' => null,
                    'name' => $combo->name, 'unit_price_minor' => $unit, 'qty' => $qty,
                    'line_total_minor' => $unit * $qty,
                    'removed' => [], 'note' => $line['note'] ?? null, 'addons' => [],
                ];

                continue;
            }

            $item = Item::query()->available()->find((int) ($line['item_id'] ?? 0));
            if ($item === null) {
                throw new InvalidArgumentException('One of the items is no longer available.');
            }
            if ($item->branch_id !== null && $item->branch_id !== $branch->id) {
                throw new InvalidArgumentException("{$item->name} is not sold at this branch.");
            }
            $variant = null;
            if (! empty($line['variant_id'])) {
                $variant = ItemVariant::query()->available()->where('item_id', $item->id)->find((int) $line['variant_id']);
                if ($variant === null) {
                    throw new InvalidArgumentException("The selected size of {$item->name} is no longer available.");
                }
            }
            $base = $variant !== null ? $variant->price_minor : $item->base_price_minor;
            $addonsTotal = array_sum(array_map(
                static fn (array $a): int => $a['addon']->price_minor * $a['qty'],
                $addonLines,
            ));
            $unit = $base + $addonsTotal;
            $priced[] = [
                'item_id' => $item->id, 'combo_id' => null, 'variant_id' => $variant?->id,
                'name' => $item->name.($variant !== null ? ' ('.$variant->name.')' : ''),
                'unit_price_minor' => $unit, 'qty' => $qty,
                'line_total_minor' => $unit * $qty,
                'removed' => array_values($line['removed'] ?? []),
                'note' => $line['note'] ?? null, 'addons' => $addonLines,
            ];
        }

        return $priced;
    }

    /** @return array<int, array{addon:Addon, qty:int}> */
    private function resolveAddons(array $addonInput): array
    {
        $resolved = [];
        $byId = [];
        foreach ($addonInput as $entry) {
            if (is_array($entry)) {
                $byId[(int) $entry['addon_id']] = max(1, (int) ($entry['quantity'] ?? 1));
            } else {
                $byId[(int) $entry] = 1;
            }
        }
        if ($byId === []) {
            return [];
        }
        $addons = Addon::query()->available()->whereIn('id', array_keys($byId))->get();
        if ($addons->count() !== count($byId)) {
            throw new InvalidArgumentException('One of the selected add-ons is unavailable.');
        }
        foreach ($addons as $addon) {
            $resolved[] = ['addon' => $addon, 'qty' => $byId[$addon->id]];
        }

        return $resolved;
    }

    /** Recompute an order's totals from its persisted lines (after split / merge / discount). */
    public function recomputeTotals(Order $order): Order
    {
        $order->loadMissing(['items.addons', 'branch']);
        // unit_price_minor already includes add-ons (see priceLines()), so
        // the subtotal is simply unit price x quantity per line.
        $subtotal = 0;
        foreach ($order->items as $item) {
            $subtotal += $item->unit_price_minor * $item->quantity;
        }
        // Discount is stored as an absolute amount; keep it, capped at the subtotal.
        $discount = min($order->discount_minor, $subtotal);
        $afterDiscount = $subtotal - $discount;
        $serviceCharge = (int) round($afterDiscount * $this->pricing->serviceChargePercentFor($order->branch) / 100);
        $tax = (int) round(($afterDiscount + $serviceCharge) * $this->pricing->taxPercentFor($order->branch) / 100);
        $deliveryFee = $order->fulfillment === FulfillmentType::Delivery ? $order->delivery_fee_minor : 0;

        $order->update([
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'service_charge_minor' => $serviceCharge,
            'tax_minor' => $tax,
            'delivery_fee_minor' => $deliveryFee,
            'total_minor' => $afterDiscount + $serviceCharge + $tax + $deliveryFee,
        ]);

        return $order->fresh();
    }

    /**
     * Record a payment against an order. Cash/card taken at the counter is
     * "paid" immediately; COD and wallet payments stay "pending" until the
     * money actually arrives (rider collection / webhook).
     *
     * @throws InvalidArgumentException when the amount exceeds the balance due.
     */
    public function recordPayment(
        Order $order,
        PaymentMethod $method,
        int $amountMinor,
        ?User $cashier = null,
        ?string $gateway = null,
        ?string $reference = null,
    ): Payment {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }
        $balance = $this->balanceDueMinor($order);
        if ($amountMinor > $balance) {
            throw new InvalidArgumentException('Payment exceeds the balance due of '.$this->pricing->format($balance).'.');
        }

        return DB::transaction(function () use ($order, $method, $amountMinor, $cashier, $gateway, $reference): Payment {
            $status = in_array($method, [PaymentMethod::Cash, PaymentMethod::Card], true)
                ? PaymentStatus::Paid
                : PaymentStatus::Pending;

            $payment = $order->payments()->create([
                'method' => $method,
                'gateway' => $gateway ?? ($method === PaymentMethod::Cash ? 'cod' : $method->value),
                'reference' => $reference ?? strtoupper($method->value).'-'.$order->order_number.'-'.now()->format('His'),
                'status' => $status,
                'amount_minor' => $amountMinor,
                'currency' => (string) config('predictchain.currency', 'PKR'),
            ]);

            if ($method === PaymentMethod::Cash && $status === PaymentStatus::Paid && $cashier !== null) {
                $shift = $this->shifts->currentShift($cashier);
                if ($shift !== null) {
                    $this->shifts->recordMovement($shift, 'sale', $amountMinor, 'Cash sale '.$order->order_number, $order->id);
                }
            }

            $this->activity->log('order.payment.recorded', $order, [
                'method' => $method->value, 'amount_minor' => $amountMinor, 'status' => $status->value,
            ], "Payment of {$this->pricing->format($amountMinor)} ({$method->value}) recorded on order #{$order->order_number}.", $cashier?->id);

            // A served table that is now fully paid is done: served -> paid.
            $fresh = $order->fresh();
            if ($fresh !== null && $fresh->status === OrderStatus::Served && $this->balanceDueMinor($fresh) === 0) {
                $this->stateMachine->transition($fresh, OrderStatus::Paid, $cashier, 'Paid in full at the counter.');
            }

            return $payment;
        });
    }

    public function balanceDueMinor(Order $order): int
    {
        $paid = (int) $order->payments()->where('status', PaymentStatus::Paid)->sum('amount_minor');

        return max(0, $order->total_minor - $paid);
    }

    public function paidAmountMinor(Order $order): int
    {
        return (int) $order->payments()->where('status', PaymentStatus::Paid)->sum('amount_minor');
    }

    /**
     * Apply a percentage discount. Above the configured no-PIN limit the
     * caller must pass $managerPinVerified = true (ShiftService verified
     * the manager PIN); otherwise an AuthorizationException is thrown and
     * nothing is written.
     */
    public function applyDiscount(Order $order, float $percent, bool $managerPinVerified, ?User $actor = null): Order
    {
        $limit = (float) config('predictchain.max_discount_percent_without_pin', 10.0);
        if ($percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('Discount must be between 0 and 100 percent.');
        }
        if ($percent > $limit && ! $managerPinVerified) {
            throw new AuthorizationException("Discounts above {$limit}% need a manager PIN.");
        }

        return DB::transaction(function () use ($order, $percent, $actor): Order {
            $order->loadMissing('items.addons');
            $subtotal = $order->items->sum('line_total_minor');
            $discount = (int) round($subtotal * $percent / 100);
            $order->discount_minor = $discount;
            $order->save();
            $this->activity->log('order.discount.applied', $order, [
                'percent' => $percent, 'discount_minor' => $discount,
            ], "Discount of {$percent}% applied to order #{$order->order_number}.", $actor?->id);

            return $this->recomputeTotals($order->fresh());
        });
    }

    /**
     * Void an order. Requires a reason (stored on the order + audit log).
     * Paid payments are not silently deleted: a pending Refund row is
     * created for each so the admin refunds queue can settle them.
     */
    public function voidOrder(Order $order, string $reason, ?User $actor = null): Order
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reason is required to void an order.');
        }

        return DB::transaction(function () use ($order, $reason, $actor): Order {
            foreach ($order->payments()->where('status', PaymentStatus::Paid)->get() as $payment) {
                Refund::create([
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'processed_by' => $actor?->id,
                    'amount_minor' => $payment->amount_minor,
                    'reason' => 'Order voided: '.$reason,
                    'status' => 'pending',
                ]);
            }
            $order->cancel_reason = $reason;
            $order->save();

            $voided = $this->stateMachine->transition($order->fresh(), OrderStatus::Voided, $actor, $reason);
            $this->activity->log('order.voided', $voided, ['reason' => $reason], "Order #{$voided->order_number} voided: {$reason}.", $actor?->id);

            return $voided;
        });
    }

    /** Move the given order-item lines into a new open tab (same table / channel). */
    public function splitBill(Order $order, array $orderItemIds, ?User $actor = null): Order
    {
        if ($order->status !== OrderStatus::Open) {
            throw new InvalidArgumentException('Only an open tab can be split.');
        }
        $lines = $order->items()->whereIn('id', $orderItemIds)->with('addons')->get();
        if ($lines->count() !== count(array_unique($orderItemIds))) {
            throw new InvalidArgumentException('One of the selected lines does not belong to this tab.');
        }
        if ($lines->isEmpty() || $lines->count() === $order->items()->count()) {
            throw new InvalidArgumentException('Choose at least one line to split off — and leave at least one line behind.');
        }

        return DB::transaction(function () use ($order, $lines, $actor): Order {
            $split = Order::create([
                'order_number' => $this->generateOrderNumber(),
                'channel' => $order->channel,
                'fulfillment' => $order->fulfillment,
                'status' => OrderStatus::Open,
                'branch_id' => $order->branch_id,
                'customer_id' => $order->customer_id,
                'table_id' => $order->table_id,
                'salesperson_id' => $actor?->id ?? $order->salesperson_id,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'special_note' => 'Split from '.$order->order_number,
                'subtotal_minor' => 0, 'tax_minor' => 0, 'service_charge_minor' => 0,
                'discount_minor' => 0, 'delivery_fee_minor' => 0, 'total_minor' => 0,
            ]);
            foreach ($lines as $line) {
                $addons = $line->addons->map(fn ($a): array => $a->only(['addon_id', 'name', 'price_minor', 'quantity']))->all();
                $newLine = $split->items()->create($line->only([
                    'item_id', 'combo_id', 'item_variant_id', 'name', 'unit_price_minor',
                    'quantity', 'line_total_minor', 'removed_ingredients', 'special_note',
                ]));
                foreach ($addons as $addon) {
                    $newLine->addons()->create($addon);
                }
                $line->addons()->delete();
                $line->delete();
            }
            $this->recomputeTotals($split);
            $this->recomputeTotals($order->fresh());
            $this->activity->log('order.split', $order, ['split_into' => $split->order_number], "Order #{$order->order_number} split; new tab #{$split->order_number}.", $actor?->id);

            return $split->fresh(['items.addons']);
        });
    }

    /** Merge one open tab into another (same branch + table). The source tab is voided with a note. */
    public function mergeTabs(Order $into, Order $from, ?User $actor = null): Order
    {
        if ($into->status !== OrderStatus::Open || $from->status !== OrderStatus::Open) {
            throw new InvalidArgumentException('Only open tabs can be merged.');
        }
        if ($into->branch_id !== $from->branch_id || $into->id === $from->id) {
            throw new InvalidArgumentException('Tabs from different branches cannot be merged.');
        }

        return DB::transaction(function () use ($into, $from, $actor): Order {
            foreach ($from->items()->with('addons')->get() as $line) {
                $addons = $line->addons->map(fn ($a): array => $a->only(['addon_id', 'name', 'price_minor', 'quantity']))->all();
                $newLine = $into->items()->create($line->only([
                    'item_id', 'combo_id', 'item_variant_id', 'name', 'unit_price_minor',
                    'quantity', 'line_total_minor', 'removed_ingredients', 'special_note',
                ]));
                foreach ($addons as $addon) {
                    $newLine->addons()->create($addon);
                }
            }
            $from->items()->delete();
            $from->cancel_reason = 'Merged into '.$into->order_number;
            $from->save();
            $this->stateMachine->transition($from->fresh(), OrderStatus::Voided, $actor, 'Merged into '.$into->order_number);
            $this->activity->log('order.merged', $into, ['merged_from' => $from->order_number], "Tab #{$from->order_number} merged into #{$into->order_number}.", $actor?->id);

            return $this->recomputeTotals($into->fresh());
        });
    }

    /** Re-order: clone a past order's lines into a fresh order for the same customer. */
    public function reorder(Order $source, array $overrides, User $salesperson): Order
    {
        $source->loadMissing(['items.addons']);
        $lines = $source->items->map(fn (OrderItem $line): array => [
            'item_id' => $line->item_id,
            'combo_id' => $line->combo_id,
            'variant_id' => $line->item_variant_id,
            'qty' => $line->quantity,
            'addon_ids' => $line->addons->map(fn ($a): array => ['addon_id' => $a->addon_id, 'quantity' => $a->quantity])->all(),
            'removed' => $line->removed_ingredients ?? [],
            'note' => $line->special_note,
        ])->all();

        return $this->createOrder(array_merge([
            'branch_id' => $source->branch_id,
            'channel' => $overrides['channel'] ?? $source->channel->value,
            'fulfillment' => $overrides['fulfillment'] ?? $source->fulfillment->value,
            'customer_id' => $source->customer_id,
            'customer_name' => $source->customer_name,
            'customer_phone' => $source->customer_phone,
            'delivery_address' => $source->delivery_address,
            'lines' => $lines,
        ], $overrides), $salesperson);
    }

    /** All open tabs (unpaid, unvoided) for a branch, oldest first. */
    public function openTabs(int $branchId): Collection
    {
        return Order::query()
            ->forBranch($branchId)
            ->where('status', OrderStatus::Open)
            ->with(['items', 'table'])
            ->orderBy('created_at')
            ->get();
    }

    public function findOrCreateCustomerByPhone(string $phone, ?string $name = null): Customer
    {
        $phone = Customer::normalizePhone($phone);

        return Customer::query()->firstOrCreate(
            ['phone' => $phone],
            ['name' => $name ?? 'Phone customer', 'is_blocked' => false],
        );
    }

    public function generateOrderNumber(): string
    {
        $date = now(config('predictchain.timezone'))->format('Ymd');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $sequence = Order::query()->whereDate('created_at', today(config('predictchain.timezone')))->count() + 1 + $attempt;
            $number = 'FB-'.$date.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            if (! Order::query()->where('order_number', $number)->exists()) {
                return $number;
            }
        }

        return 'FB-'.$date.'-'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** Daily counter token, e.g. "042" — resets every day, per branch. */
    public function nextTokenNumber(Branch $branch): string
    {
        $count = Order::query()
            ->forBranch($branch->id)
            ->where('channel', OrderChannel::Counter)
            ->whereDate('created_at', today(config('predictchain.timezone')))
            ->count();

        return str_pad((string) ($count + 1), 3, '0', STR_PAD_LEFT);
    }
}
