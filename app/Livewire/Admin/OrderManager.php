<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Refund;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\OrderStateMachine;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Orders: search/filter, status change, refund, reassign, full timeline.
 * Status changes go through OrderStateMachine — the single authority on
 * legal moves — so an admin can never jump e.g. delivered -> preparing.
 */
#[Layout('admin.layout')]
#[Title('Orders — PredictChain Admin')]
final class OrderManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $channelFilter = '';

    public ?int $branchFilter = null;

    public string $dateFilter = '';

    public ?int $selectedOrderId = null;

    public string $newStatus = '';

    public string $statusNote = '';

    public ?int $reassignTo = null;

    public ?int $assignRiderTo = null;

    public string $refundAmount = '';

    public string $refundReason = '';

    public string $notice = '';

    public string $error = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Order::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function selectOrder(int $id): void
    {
        $order = Order::findOrFail($id);
        Gate::authorize('view', $order);
        $this->selectedOrderId = $id;
        $this->newStatus = '';
        $this->refundAmount = '';
        $this->refundReason = '';
        $this->error = '';
    }

    public function changeStatus(ActivityLogService $logs): void
    {
        $order = Order::findOrFail($this->selectedOrderId);
        Gate::authorize('update', $order);

        $current = $order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status;
        $target = $this->newStatus;

        // The state machine is the single authority on legal moves —
        // the old local ALLOWED map drifted from it (it allowed
        // ready->served for online orders, which the machine forbids).
        try {
            app(OrderStateMachine::class)->transition(
                $order,
                OrderStatus::from($target),
                auth()->user(),
                $this->statusNote ?: null,
            );
        } catch (InvalidOrderTransitionException|\ValueError) {
            $this->error = "Cannot move an order from {$current} to {$target}.";

            return;
        }

        $logs->log('orders.status_changed', $order, ['from' => $current, 'to' => $target, 'note' => $this->statusNote]);
        $this->notice = "Order #{$order->order_number} is now {$target}.";
        $this->statusNote = '';
    }

    public function refundOrder(ActivityLogService $logs): void
    {
        $order = Order::with('payments')->findOrFail($this->selectedOrderId);
        Gate::authorize('refund', $order);

        $amountMinor = (int) round((float) $this->refundAmount * 100);
        if ($amountMinor <= 0 || $amountMinor > $order->total_minor) {
            $this->error = 'Refund amount must be between Rs 0 and the order total.';

            return;
        }
        if ($this->refundReason === '') {
            $this->error = 'A refund reason is required.';

            return;
        }

        $payment = $order->payments->firstWhere('status', PaymentStatus::Paid)
            ?? $order->payments->first();

        Refund::create([
            'order_id' => $order->id,
            'payment_id' => $payment?->id,
            'processed_by' => auth()->id(),
            'amount_minor' => $amountMinor,
            'reason' => $this->refundReason,
            'status' => 'completed',
        ]);

        $alreadyRefunded = (int) $order->refunds()->sum('amount_minor');
        if ($alreadyRefunded >= $order->total_minor) {
            $order->update(['status' => OrderStatus::Refunded]);
        }

        $logs->log('orders.refunded', $order, ['amount_minor' => $amountMinor, 'reason' => $this->refundReason], 'Refund of '.money($amountMinor)." on order #{$order->order_number}.");
        $this->notice = 'Refund recorded: '.money($amountMinor).'.';
        $this->refundAmount = '';
        $this->refundReason = '';
    }

    public function reassign(): void
    {
        $order = Order::findOrFail($this->selectedOrderId);
        Gate::authorize('update', $order);
        $this->validate(['reassignTo' => ['required', 'exists:users,id']]);

        $old = $order->salesperson?->name ?? 'unassigned';
        $order->update(['salesperson_id' => $this->reassignTo]);
        $this->notice = "Order #{$order->order_number} reassigned from {$old} to {$order->fresh()->salesperson?->name}.";
    }

    /** Assign (or reassign) the rider who delivers this order. */
    public function assignRider(): void
    {
        $order = Order::findOrFail($this->selectedOrderId);
        Gate::authorize('update', $order);
        $this->validate(['assignRiderTo' => ['required', 'exists:users,id']]);

        $rider = User::query()->where('id', $this->assignRiderTo)
            ->where('role', 'rider')->where('is_active', true)->firstOrFail();
        $old = $order->rider?->name ?? 'unassigned';
        $order->update(['rider_id' => $rider->id]);
        $this->notice = "Order #{$order->order_number} rider changed from {$old} to {$rider->name}.";
    }

    public function render()
    {
        $orders = Order::with(['customer', 'branch', 'salesperson', 'rider'])
            ->when($this->search, fn ($q) => $q->where('order_number', 'like', '%'.$this->search.'%')
                ->orWhere('customer_name', 'like', '%'.$this->search.'%')
                ->orWhere('customer_phone', 'like', '%'.$this->search.'%'))
            ->when($this->statusFilter, fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->channelFilter, fn ($q) => $q->where('channel', $this->channelFilter))
            ->when($this->branchFilter, fn ($q) => $q->where('branch_id', $this->branchFilter))
            ->when($this->dateFilter, fn ($q) => $q->whereDate('created_at', $this->dateFilter))
            ->orderByDesc('created_at')
            ->paginate(15);

        $selected = $this->selectedOrderId !== null
            ? Order::with(['items.item', 'items.addons', 'payments', 'refunds', 'statusHistory.changedBy', 'customer.addresses', 'table', 'salesperson', 'rider'])->find($this->selectedOrderId)
            : null;

        return view('livewire.admin.order-manager', [
            'orders' => $orders,
            'selected' => $selected,
            'branches' => Branch::orderBy('name')->get(),
            'salespeople' => User::role('sales')->where('is_active', true)->orderBy('name')->get(),
            'riders' => User::role('rider')->where('is_active', true)->orderBy('name')->get(),
            'allowedNext' => $selected !== null ? array_map(
                fn (OrderStatus $s): string => $s->value,
                OrderStateMachine::allowedTransitions($selected),
            ) : [],
        ]);
    }
}
