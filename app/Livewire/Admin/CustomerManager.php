<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Customer;
use App\Services\ActivityLogService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('admin.layout')]
#[Title('Customers — PredictChain Admin')]
final class CustomerManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filter = 'all'; // all | blocked

    public ?int $selectedCustomerId = null;

    public string $notes = '';

    public string $notice = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('customers.view') || auth()->user()?->hasRole('admin'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function selectCustomer(int $id): void
    {
        $customer = Customer::findOrFail($id);
        $this->selectedCustomerId = $id;
        $this->notes = $customer->notes ?? '';
    }

    public function saveNotes(ActivityLogService $logs): void
    {
        $customer = Customer::findOrFail($this->selectedCustomerId);
        $this->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $customer->update(['notes' => $this->notes ?: null]);
        $logs->log('customers.notes_updated', $customer, ['notes' => $this->notes]);
        $this->notice = 'Notes saved.';
    }

    public function toggleBlock(ActivityLogService $logs): void
    {
        $customer = Customer::findOrFail($this->selectedCustomerId);
        $customer->update(['is_blocked' => ! $customer->is_blocked]);
        $logs->log(
            $customer->is_blocked ? 'customers.blocked' : 'customers.unblocked',
            $customer,
            ['phone' => $customer->phone],
            "Customer {$customer->name} ({$customer->phone}) ".($customer->is_blocked ? 'added to' : 'removed from').' the blocklist.',
        );
        $this->notice = $customer->is_blocked ? 'Customer blocked. They can no longer place online orders.' : 'Customer unblocked.';
    }

    public function render()
    {
        $customers = Customer::withCount('orders')
            ->withSum(['orders as lifetime_minor' => fn ($q) => $q->whereNotIn('status', ['cancelled', 'voided', 'refunded'])], 'total_minor')
            ->when($this->search, fn ($q) => $q->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('phone', 'like', '%'.$this->search.'%')
                ->orWhere('email', 'like', '%'.$this->search.'%'))
            ->when($this->filter === 'blocked', fn ($q) => $q->where('is_blocked', true))
            ->orderByDesc('updated_at')
            ->paginate(15);

        $selected = $this->selectedCustomerId !== null
            ? Customer::with(['orders.branch', 'orders.items', 'addresses'])->find($this->selectedCustomerId)
            : null;

        return view('livewire.admin.customer-manager', [
            'customers' => $customers,
            'selected' => $selected,
        ]);
    }
}
