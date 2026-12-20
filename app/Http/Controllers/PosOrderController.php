<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\Pos\ApplyDiscountRequest;
use App\Http\Requests\Pos\MergeTabsRequest;
use App\Http\Requests\Pos\PosOrderRequest;
use App\Http\Requests\Pos\SplitBillRequest;
use App\Http\Requests\Pos\VoidOrderRequest;
use App\Models\Order;
use App\Services\PosService;
use App\Services\ReceiptService;
use App\Services\ShiftService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * HTTP API for the counter POS (the interactive screen itself is the
 * CounterPos Livewire component). Every action here is also reachable
 * from the component, so the offline-sync client and tests share one
 * code path: PosService.
 */
final class PosOrderController extends Controller
{
    public function __construct(
        private readonly PosService $pos,
        private readonly ShiftService $shifts,
        private readonly ReceiptService $receipts,
    ) {}

    public function store(PosOrderRequest $request): JsonResponse
    {
        $order = $this->pos->createOrder($request->orderData(), $request->user());
        $data = $request->validated();

        if (! empty($data['payment_method']) && ! empty($data['payment_amount_minor'])) {
            $this->pos->recordPayment(
                $order,
                PaymentMethod::from($data['payment_method']),
                (int) $data['payment_amount_minor'],
                $request->user(),
            );
            $order = $order->fresh(['items.addons', 'payments']);
        }

        return response()->json(['order' => $order], 201);
    }

    /** Hold = nothing to do server-side: an open tab IS the held state. */
    public function hold(Order $order): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json(['order' => $order->fresh(), 'held' => true]);
    }

    public function resume(Order $order): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json(['order' => $order->load(['items.addons', 'table'])]);
    }

    public function merge(Order $order, MergeTabsRequest $request): JsonResponse
    {
        $this->authorize('update', $order);
        $from = Order::query()->findOrFail((int) $request->validated()['from_order_id']);
        $this->authorize('update', $from);

        return response()->json(['order' => $this->pos->mergeTabs($order, $from, $request->user())]);
    }

    public function split(Order $order, SplitBillRequest $request): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json([
            'original' => $order->fresh(),
            'split' => $this->pos->splitBill($order, $request->validated()['order_item_ids'], $request->user()),
        ]);
    }

    public function discount(Order $order, ApplyDiscountRequest $request): JsonResponse
    {
        $this->authorize('applyDiscount', $order);
        $data = $request->validated();
        $percent = (float) $data['percent'];
        $limit = (float) config('predictchain.max_discount_percent_without_pin', 10.0);
        $pinVerified = false;

        if ($percent > $limit) {
            $pinVerified = $this->shifts->verifyManagerPin((string) ($data['manager_pin'] ?? ''), $order->branch_id);
            if (! $pinVerified) {
                throw new AuthorizationException('A valid manager PIN is required for a discount above '.$limit.'%.');
            }
        }

        return response()->json(['order' => $this->pos->applyDiscount($order, $percent, $pinVerified, $request->user())]);
    }

    public function void(Order $order, VoidOrderRequest $request): JsonResponse
    {
        $this->authorize('void', $order);
        $data = $request->validated();
        if (! $this->shifts->verifyManagerPin($data['manager_pin'], $order->branch_id)) {
            throw new AuthorizationException('A valid manager PIN is required to void an order.');
        }

        return response()->json(['order' => $this->pos->voidOrder($order, $data['reason'], $request->user())]);
    }

    /** 80mm thermal receipt (HTML for the browser print dialog). */
    public function receipt(Order $order, Request $request): Response
    {
        $this->authorize('view', $order);
        if ($request->query('format') === 'pdf') {
            return $this->receipts->downloadPdf($order);
        }

        return response($this->receipts->thermalHtml($order));
    }

    public function kitchenTicket(Order $order): Response
    {
        $this->authorize('view', $order);

        return response($this->receipts->kitchenTicketHtml($order));
    }
}
