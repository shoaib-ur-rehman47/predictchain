<?php

declare(strict_types=1);

namespace App\Livewire\Sales;

use App\Models\Order;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/** The salesperson's own orders, today by default, filterable by status. */
final class MyOrders extends Component
{
    use WithPagination;

    public string $statusFilter = 'all';

    public string $dateFilter = 'today';

    public function render(): View
    {
        $query = Order::query()
            ->where('salesperson_id', auth()->id())
            ->with(['items', 'table'])
            ->orderByDesc('created_at');

        if ($this->dateFilter === 'today') {
            $query->today();
        } elseif ($this->dateFilter === 'week') {
            $query->where('created_at', '>=', now()->subWeek());
        }
        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.sales.my-orders', [
            'orders' => $query->paginate(15),
        ]);
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }
}
