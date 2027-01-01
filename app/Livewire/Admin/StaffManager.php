<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('admin.layout')]
#[Title('Staff — PredictChain Admin')]
final class StaffManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public ?int $editingUserId = null;

    public array $form = [];

    public string $newPin = '';

    public string $notice = '';

    public string $error = '';

    public ?int $activityUserId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
        $this->resetForm();
    }

    public function newStaff(): void
    {
        $this->resetForm();
        $this->dispatch('scroll-to-edit-form', id: 'staff-edit-form', focus: 'staff-name');
    }

    public function resetForm(): void
    {
        $this->editingUserId = null;
        $this->form = ['name' => '', 'email' => '', 'phone' => '', 'password' => '', 'role' => 'sales', 'branch_id' => null, 'pin' => '', 'commission_rate' => '0', 'is_active' => true];
    }

    public function editUser(int $id): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);
        $this->editingUserId = $user->id;
        $this->form = [
            'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone ?? '',
            'password' => '', 'role' => $user->role, 'branch_id' => $user->branch_id,
            'pin' => '', 'commission_rate' => (string) $user->commission_rate, 'is_active' => $user->is_active,
        ];
        $this->dispatch('scroll-to-edit-form', id: 'staff-edit-form', focus: 'staff-name');
    }

    public function saveUser(ActivityLogService $logs): void
    {
        $rules = [
            'form.name' => ['required', 'string', 'max:120'],
            'form.email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->editingUserId)],
            'form.phone' => ['nullable', 'string', 'max:20'],
            'form.role' => ['required', Rule::in(['admin', 'sales', 'kitchen', 'rider'])],
            'form.branch_id' => ['nullable', 'exists:branches,id'],
            'form.pin' => ['nullable', 'string', 'size:4'],
            'form.commission_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'form.is_active' => ['boolean'],
        ];
        if ($this->editingUserId === null) {
            $rules['form.password'] = ['required', 'string', 'min:8'];
        } else {
            $rules['form.password'] = ['nullable', 'string', 'min:8'];
        }
        $data = $this->validate($rules)['form'];

        $attrs = [
            'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?: null,
            'role' => $data['role'], 'branch_id' => $data['branch_id'] ?: null,
            'commission_rate' => (float) ($data['commission_rate'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
        if (($data['password'] ?? '') !== '') {
            $attrs['password'] = Hash::make($data['password']);
        }
        if (($data['pin'] ?? '') !== '') {
            $attrs['pin_hash'] = Hash::make($data['pin']);
        }

        if ($this->editingUserId !== null) {
            $user = User::findOrFail($this->editingUserId);
            Gate::authorize('update', $user);
            $user->update($attrs);
            $user->syncRoles([$data['role']]);
            $logs->log('staff.updated', $user, ['role' => $data['role'], 'branch_id' => $attrs['branch_id']]);
            $this->notice = "Updated {$user->name}.";
        } else {
            Gate::authorize('create', User::class);
            $user = User::create($attrs);
            $user->assignRole($data['role']);
            $logs->log('staff.created', $user, ['role' => $data['role'], 'email' => $data['email']]);
            $this->notice = "Created {$user->name}. Temporary password must be changed at first login.";
        }
        $this->resetForm();
    }

    public function toggleActive(int $id, ActivityLogService $logs): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);
        if ($user->id === auth()->id()) {
            $this->error = 'You cannot disable your own account.';

            return;
        }
        $user->update(['is_active' => ! $user->is_active]);
        $logs->log($user->is_active ? 'staff.enabled' : 'staff.disabled', $user, ['email' => $user->email]);
        $this->notice = $user->is_active ? "{$user->name} enabled." : "{$user->name} disabled.";
    }

    public function resetPin(int $id, ActivityLogService $logs): void
    {
        $user = User::findOrFail($id);
        Gate::authorize('update', $user);
        $this->validate(['newPin' => ['required', 'string', 'size:4']]);
        $user->update(['pin_hash' => Hash::make($this->newPin)]);
        $logs->log('staff.pin_reset', $user, [], 'POS PIN reset (new PIN is never logged).');
        $this->notice = "PIN reset for {$user->name}. Give them the new PIN in person — it is not shown or stored anywhere else.";
        $this->newPin = '';
    }

    public function showActivity(int $id): void
    {
        $this->activityUserId = $id;
        $this->dispatch('scroll-to-edit-form', id: 'staff-activity');
    }

    public function render()
    {
        $staff = User::query()
            ->whereIn('role', ['admin', 'sales', 'kitchen', 'rider'])
            ->when($this->search, fn ($q) => $q->where('name', 'like', '%'.$this->search.'%')->orWhere('email', 'like', '%'.$this->search.'%'))
            ->when($this->roleFilter, fn ($q) => $q->where('role', $this->roleFilter))
            ->withCount('salesOrders')
            ->orderBy('role')->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.staff-manager', [
            'staff' => $staff,
            'branches' => Branch::orderBy('name')->get(),
            'activity' => $this->activityUserId !== null
                ? ActivityLog::where('user_id', $this->activityUserId)->orderByDesc('created_at')->limit(30)->get()
                : collect(),
            'activityUser' => $this->activityUserId !== null ? User::find($this->activityUserId) : null,
        ]);
    }
}
