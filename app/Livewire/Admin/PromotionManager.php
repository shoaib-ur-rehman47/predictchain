<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Promotion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('admin.layout')]
#[Title('Promotions — PredictChain Admin')]
final class PromotionManager extends Component
{
    use WithPagination;

    public ?int $editingId = null;

    public array $form = [];

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Promotion::class);
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->form = [
            'code' => '', 'name' => '', 'type' => 'percent', 'value' => '',
            'max_discount' => '', 'minimum_order' => '0', 'usage_limit' => '',
            'per_customer_limit' => '1', 'starts_at' => '', 'ends_at' => '', 'is_active' => true,
        ];
    }

    public function editPromotion(int $id): void
    {
        $promo = Promotion::findOrFail($id);
        Gate::authorize('update', $promo);
        $this->editingId = $promo->id;
        $this->form = [
            'code' => $promo->code, 'name' => $promo->name, 'type' => $promo->type,
            // For percent promos value_minor stores the percent; for fixed it stores rupees minor.
            'value' => $promo->type === 'percent' ? (string) $promo->value_minor : (string) ($promo->value_minor / 100),
            'max_discount' => $promo->max_discount_minor !== null ? (string) ($promo->max_discount_minor / 100) : '',
            'minimum_order' => (string) ($promo->minimum_order_minor / 100),
            'usage_limit' => $promo->usage_limit !== null ? (string) $promo->usage_limit : '',
            'per_customer_limit' => (string) ($promo->per_customer_limit ?? 1),
            'starts_at' => $promo->starts_at?->format('Y-m-d\TH:i') ?? '',
            'ends_at' => $promo->ends_at?->format('Y-m-d\TH:i') ?? '',
            'is_active' => $promo->is_active,
        ];
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.code' => ['nullable', 'string', 'max:30', 'alpha_dash', Rule::unique('promotions', 'code')->ignore($this->editingId)],
            // Empty code = automatic deal (scheduled deal / happy hour), applied without a code.
            'form.name' => ['required', 'string', 'max:120'],
            'form.type' => ['required', Rule::in(['percent', 'fixed', 'free_delivery'])],
            'form.value' => ['required_unless:form.type,free_delivery', 'numeric', 'min:0'],
            'form.max_discount' => ['nullable', 'numeric', 'min:0'],
            'form.minimum_order' => ['nullable', 'numeric', 'min:0'],
            'form.usage_limit' => ['nullable', 'integer', 'min:1'],
            'form.per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'form.starts_at' => ['nullable', 'date'],
            'form.ends_at' => ['nullable', 'date', 'after_or_equal:form.starts_at'],
        ])['form'];

        $valueMinor = $data['type'] === 'percent'
            ? (int) $data['value']
            : (int) round((float) $data['value'] * 100);

        $attrs = [
            'code' => ($data['code'] ?? '') !== '' ? strtoupper($data['code']) : null, 'name' => $data['name'], 'type' => $data['type'],
            'value_minor' => $data['type'] === 'free_delivery' ? 0 : $valueMinor,
            'max_discount_minor' => ($data['max_discount'] ?? '') !== '' ? (int) round((float) $data['max_discount'] * 100) : null,
            'minimum_order_minor' => (int) round((float) ($data['minimum_order'] ?? 0) * 100),
            'usage_limit' => ($data['usage_limit'] ?? '') !== '' ? (int) $data['usage_limit'] : null,
            'per_customer_limit' => (int) ($data['per_customer_limit'] ?? 1),
            'starts_at' => $data['starts_at'] ?: null,
            'ends_at' => $data['ends_at'] ?: null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];

        if ($this->editingId !== null) {
            $promo = Promotion::findOrFail($this->editingId);
            Gate::authorize('update', $promo);
            $promo->update($attrs);
        } else {
            Gate::authorize('create', Promotion::class);
            $promo = Promotion::create($attrs);
        }

        $this->notice = 'Promotion “'.($promo->code ?? $promo->name).'” saved.';
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $promo = Promotion::findOrFail($id);
        Gate::authorize('update', $promo);
        $promo->update(['is_active' => ! $promo->is_active]);
    }

    public function deletePromotion(int $id): void
    {
        $promo = Promotion::findOrFail($id);
        Gate::authorize('delete', $promo);
        $promo->delete();
        $this->notice = "Promotion “{$promo->code}” deleted.";
    }

    public function render()
    {
        return view('livewire.admin.promotion-manager', [
            'promotions' => Promotion::withCount('redemptions')->orderByDesc('created_at')->paginate(15),
        ]);
    }
}
