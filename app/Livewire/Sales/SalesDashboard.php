<?php

declare(strict_types=1);

namespace App\Livewire\Sales;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\CommissionService;
use App\Services\OrderStateMachine;
use App\Services\ShiftService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Salesperson home: the incoming online queue (accept / reject with a
 * prep-time estimate), my orders today, my shift, and my commission.
 * Only the salesperson's own figures are shown — CommissionService
 * throws if another salesperson's data is requested.
 */
final class SalesDashboard extends Component
{
    public ?int $prepMinutes = 20;

    public ?string $rejectReason = null;

    public ?string $notice = null;

    public ?string $error = null;

    public function render(): View
    {
        $user = auth()->user();
        $branchId = (int) ($user->branch_id ?? config('predictchain.default_branch_id', 1));

        $incoming = Order::query()
            ->forBranch($branchId)
            ->whereIn('status', [OrderStatus::PendingPayment, OrderStatus::Received])
            ->whereIn('channel', ['online', 'phone'])
            ->with(['items', 'customer'])
            ->orderBy('created_at')
            ->get();

        $myOrdersToday = Order::query()
            ->where('salesperson_id', $user->id)
            ->today()
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('livewire.sales.sales-dashboard', [
            'incoming' => $incoming,
            'myOrdersToday' => $myOrdersToday,
            'shift' => app(ShiftService::class)->currentShift($user),
            'commission' => app(CommissionService::class)->todaySummary($user, $user),
        ])->layout('layouts.staff');
    }

    public function acceptOrder(int $orderId, OrderStateMachine $stateMachine): void
    {
        $this->error = null;
        $order = Order::query()->findOrFail($orderId);
        $this->authorize('viewIncomingQueue', $order);

        try {
            $order->salesperson_id = auth()->id();
            $order->scheduled_for = now()->addMinutes(max(5, (int) ($this->prepMinutes ?? 20)));
            $order->save();
            $stateMachine->transition($order->fresh(), OrderStatus::Accepted, auth()->user(), 'Accepted, prep estimate '.(int) ($this->prepMinutes ?? 20).' min.');
            $this->notice = 'Order #'.$order->order_number.' accepted.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function rejectOrder(int $orderId, OrderStateMachine $stateMachine): void
    {
        $this->error = null;
        $order = Order::query()->findOrFail($orderId);
        $this->authorize('viewIncomingQueue', $order);
        $reason = trim((string) ($this->rejectReason ?? ''));
        if ($reason === '') {
            $this->error = 'Give a reason before rejecting an order.';

            return;
        }

        try {
            $stateMachine->transition($order, OrderStatus::Cancelled, auth()->user(), $reason);
            $this->notice = 'Order #'.$order->order_number.' rejected: '.$reason.'.';
            $this->rejectReason = null;
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }
}
