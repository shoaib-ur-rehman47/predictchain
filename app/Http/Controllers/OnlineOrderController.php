<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\ValidatePromoRequest;
use App\Http\Resources\OrderResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\OrderStateMachine;
use App\Services\PricingService;
use App\Services\PromoService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Online checkout. Thin by design: validation lives in CheckoutRequest,
 * money and order creation in OrderService, gateway calls behind the
 * PaymentGateway contract resolved from config/payment.php.
 */
class OnlineOrderController extends Controller
{
    public function checkout(CartService $cart, PricingService $pricing, PromoService $promos): View|RedirectResponse
    {
        if ($cart->isEmpty()) {
            return redirect()->route('menu')->with('notice', 'Your cart is empty — pick something from the menu first.');
        }

        $branchId = (int) session('predictchain.branch_id', config('predictchain.default_branch_id', 1));
        $branch = Branch::query()->active()->find($branchId) ?? Branch::query()->active()->firstOrFail();
        $fulfillment = (string) session('predictchain.fulfillment', 'delivery');

        $promotion = null;
        $code = session('predictchain.promo_code');
        if (is_string($code) && $code !== '') {
            $promotion = $promos->findValid($code, $pricing->subtotal($cart->pricedLines()), null);
        }

        return view('online.checkout', [
            'branch' => $branch,
            'branches' => Branch::query()->active()->orderBy('name')->get(),
            'lines' => $cart->pricedLines(),
            'totals' => $cart->totals($branch, $promotion, $fulfillment, $this->deliveryFeeFor($branch)),
            'promotion' => $promotion,
            'fulfillment' => $fulfillment,
            'pricing' => $pricing,
        ]);
    }

    public function store(CheckoutRequest $request, OrderService $orders, CartService $cart): RedirectResponse
    {
        $order = $orders->createOnlineOrder($request->validated(), $request->user(), $cart);
        session(['predictchain.last_order_id' => $order->id]);

        if ($order->payments()->where('method', 'cod')->exists()) {
            return redirect()->route('online.confirmation', $order->order_number);
        }

        return $this->startOnlinePayment($order);
    }

    public function confirmation(Order $order): View|RedirectResponse
    {
        $this->authorizeConfirmation($order);

        return view('online.confirmation', [
            'order' => $order->load(['items.addons', 'statusHistory', 'branch', 'payments']),
            'paymentAction' => session('payment_action'),
            'stripeClientSecret' => session('stripe_client_secret'),
            'stripeKey' => (string) config('payment.gateways.stripe.key'),
        ]);
    }

    /**
     * POST /orders/{order}/cancel — guest cancellation for online orders.
     *
     * Ownership proof is one of: the authenticated customer who placed
     * the order, the browser session that placed it
     * (predictchain.last_order_id, set at checkout), or the phone number
     * used for the order (same credential as order tracking). A wrong
     * phone, or no credential at all, is a 403 — never another
     * customer's order. Cancellation is only possible before the
     * kitchen starts (spec rule); past that point it is a 422 and the
     * customer is told to call the branch. Only the online/phone
     * channel can be cancelled here — on-site orders are voided at the
     * counter with a manager PIN instead.
     */
    public function cancel(Order $order, Request $request, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        if (! in_array($order->channel, [OrderChannel::Online, OrderChannel::Phone], true)) {
            return response()->json([
                'message' => 'Only online orders can be cancelled here. On-site orders are voided at the counter.',
            ], 422);
        }

        $isOwner = ($order->customer !== null && $order->customer->user_id !== null && auth()->id() === $order->customer->user_id)
            || session('predictchain.last_order_id') === $order->id;

        if ($isOwner) {
            $phone = $order->customer_phone ?? '';
        } elseif (is_string($data['phone'] ?? null) && $data['phone'] !== '') {
            $phone = $data['phone'];

            if ($orders->normalizePhone($order->customer_phone ?? '') !== $orders->normalizePhone($phone)) {
                abort(403, 'That phone number does not match this order.');
            }
        } else {
            abort(403, 'Provide the phone number used for this order, or sign in as the customer who placed it.');
        }

        if (! $order->isCancellable()) {
            return response()->json([
                'message' => 'This order can no longer be cancelled — the kitchen has already started it. Call the branch and we will help.',
            ], 422);
        }

        $orders->cancelOnlineOrder($order, $phone, $data['reason'] ?? null);

        return response()->json([
            'message' => 'Order '.$order->order_number.' is cancelled.',
            'order' => new OrderResource($order->fresh()->load('statusHistory')),
        ]);
    }

    /**
     * Validate a promo code against a cart subtotal without placing an
     * order. Guest-accessible (the cart runs before checkout). A bad
     * code is a 422 with a specific reason — never a 500 — and no
     * redemption is recorded here; that happens in OrderService when
     * the order is actually placed.
     */
    public function validatePromo(ValidatePromoRequest $request, PromoService $promos): JsonResponse
    {
        $data = $request->validated();
        $customer = null;
        if (! empty($data['customer_phone'])) {
            $customer = Customer::query()
                ->byPhone((string) $data['customer_phone'])
                ->first();
        }

        $result = $promos->validateWithReason(
            (string) $data['code'],
            (int) $data['subtotal_minor'],
            $customer,
        );
        $promotion = $result['promotion'];

        if ($promotion === null || $result['reason'] !== null) {
            $message = match ($result['reason']) {
                'unknown' => 'We do not recognise that promo code.',
                'not_live' => 'That promo code is not active right now.',
                'usage_limit' => 'That promo code has reached its usage limit.',
                'below_minimum' => 'That promo code needs a minimum order of '.money((int) $promotion->minimum_order_minor).'.',
                'per_customer_limit' => 'You have already used that promo code the maximum number of times.',
                default => 'That promo code is not valid for this order.',
            };

            return response()->json(['valid' => false, 'reason' => $result['reason'], 'message' => $message], 422);
        }

        $subtotal = (int) $data['subtotal_minor'];

        return response()->json([
            'valid' => true,
            'code' => $promotion->code,
            'name' => $promotion->name,
            'type' => $promotion->type,
            'discount_minor' => $promos->discountFor($promotion, $subtotal),
            'free_delivery' => $promotion->type === 'free_delivery',
            'minimum_order_minor' => $promotion->minimum_order_minor,
        ]);
    }

    /**
     * Hands a non-COD order to its gateway. Redirect gateways
     * (JazzCash/Easypaisa) send the browser away; Stripe returns a client
     * secret for confirmation on the confirmation page. When a gateway
     * driver class is not installed yet, the order stays pending_payment
     * and the confirmation page says so honestly instead of failing the
     * order — the branch follows up with a payment link.
     */
    private function startOnlinePayment(Order $order): RedirectResponse
    {
        $payment = $order->payments()->latest()->firstOrFail();
        $gatewayKey = match ($payment->method->value) {
            'card' => 'stripe',
            'jazzcash' => 'jazzcash',
            'easypaisa' => 'easypaisa',
            default => null,
        };

        $driver = $gatewayKey !== null ? config("payment.gateways.{$gatewayKey}.driver") : null;
        if (! is_string($driver) || ! class_exists($driver)) {
            Log::warning('PredictChain: payment gateway driver missing, order left pending payment.', [
                'order_number' => $order->order_number,
                'gateway' => $gatewayKey,
                'driver' => $driver,
            ]);

            return redirect()->route('online.confirmation', $order->order_number)
                ->with('notice', 'Your order is in. Online payment for this method is being set up — the branch will send your payment link by SMS shortly.');
        }

        $result = app($driver)->charge($order, $payment);
        $payment->update([
            'reference' => $result->reference ?? $payment->reference,
            'gateway_response' => $result->raw,
            'status' => match ($result->status) {
                'succeeded' => PaymentStatus::Paid,
                'failed' => PaymentStatus::Failed,
                default => PaymentStatus::Pending,
            },
        ]);

        if ($result->isSucceeded() && $order->status === OrderStatus::PendingPayment) {
            (new OrderStateMachine)->transition($order, OrderStatus::Received, null, 'Payment confirmed online');
        }

        if ($result->redirectUrl !== null) {
            return redirect()->away($result->redirectUrl);
        }

        if ($result->status === 'requires_action') {
            $clientSecret = $result->raw['client_secret'] ?? $result->raw['clientSecret'] ?? null;
            if (is_string($clientSecret)) {
                session(['stripe_client_secret' => $clientSecret, 'payment_action' => 'requires_action']);
            }
        }

        if ($result->isFailed()) {
            return redirect()->route('online.confirmation', $order->order_number)
                ->with('payment_error', $result->message ?? 'The payment did not go through. Your order is saved — try again from the confirmation page or pay cash on delivery.');
        }

        return redirect()->route('online.confirmation', $order->order_number);
    }

    private function authorizeConfirmation(Order $order): void
    {
        $allowed = session('predictchain.last_order_id') === $order->id
            || ($order->customer !== null && $order->customer->user_id !== null && auth()->id() === $order->customer->user_id);

        if (! $allowed) {
            abort(403, 'That order confirmation is private to the person who placed it. Use order tracking with your phone number instead.');
        }
    }

    private function deliveryFeeFor(Branch $branch): int
    {
        return $branch->deliveryZones()->active()->orderBy('fee_minor')->first()?->fee_minor
            ?? (int) config('predictchain.delivery.default_fee_minor', 15000);
    }
}
