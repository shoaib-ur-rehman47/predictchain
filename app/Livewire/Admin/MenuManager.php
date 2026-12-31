<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\AddonGroup;
use App\Models\Category;
use App\Models\Combo;
use App\Models\Item;
use App\Models\ItemImage;
use App\Models\ItemVariant;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Menu management: categories, items (incl. product photo upload), variants, add-ons, combos.
 * Hand-built Livewire tables (no table package). Cost price is only
 * rendered when the policy allows it — see the Blade view.
 */
#[Layout('admin.layout')]
#[Title('Menu — PredictChain Admin')]
final class MenuManager extends Component
{
    use WithFileUploads, WithPagination;

    public string $tab = 'items';

    public string $search = '';

    public ?int $categoryFilter = null;

    public string $sortBy = 'sort_order';

    public string $sortDir = 'asc';

    // Item form state.
    public ?int $editingItemId = null;

    public array $itemForm = [];

    public array $variantRows = [['name' => '', 'price' => '']];

    public array $selectedAddonGroups = [];

    /** Uploaded product photo (Livewire temporary upload), saved as the approved image. */
    public $itemPhoto;

    // Category form state.
    public ?int $editingCategoryId = null;

    public array $categoryForm = [];

    // Combo form state.
    public ?int $editingComboId = null;

    public array $comboForm = [];

    public array $comboItems = [['item_id' => '', 'quantity' => 1]];

    public $importFile;

    public string $notice = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Item::class);
        $this->resetItemForm();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDir = 'asc';
        }
    }

    // ---- Items -----------------------------------------------------------

    public function resetItemForm(): void
    {
        $this->resetErrorBag();
        $this->editingItemId = null;
        $this->itemForm = [
            'category_id' => null, 'branch_id' => null, 'name' => '', 'description' => '',
            'base_price' => '', 'cost_price' => '', 'is_available' => true, 'is_featured' => false,
            'is_spicy' => false, 'is_vegetarian' => false, 'prep_time_minutes' => 15,
            'sort_order' => 0, 'allergens' => '', 'nutrition_calories' => '',
        ];
        $this->variantRows = [['name' => '', 'price' => '']];
        $this->selectedAddonGroups = [];
        $this->itemPhoto = null;
    }

    public function editItem(int $id): void
    {
        $item = Item::with(['variants', 'addonGroups'])->findOrFail($id);
        Gate::authorize('update', $item);
        $this->resetErrorBag();
        $this->editingItemId = $item->id;
        $this->itemForm = [
            'category_id' => $item->category_id, 'branch_id' => $item->branch_id,
            'name' => $item->name, 'description' => $item->description ?? '',
            'base_price' => $item->base_price_minor / 100,
            'cost_price' => $item->cost_price_minor !== null ? $item->cost_price_minor / 100 : '',
            'is_available' => $item->is_available, 'is_featured' => $item->is_featured,
            'is_spicy' => $item->is_spicy, 'is_vegetarian' => $item->is_vegetarian,
            'prep_time_minutes' => $item->prep_time_minutes, 'sort_order' => $item->sort_order,
            'allergens' => implode(', ', $item->allergens ?? []),
            'nutrition_calories' => $item->nutrition['calories'] ?? '',
        ];
        $this->variantRows = $item->variants->map(fn ($v) => ['name' => $v->name, 'price' => $v->price_minor / 100])->all()
            ?: [['name' => '', 'price' => '']];
        $this->selectedAddonGroups = $item->addonGroups->pluck('id')->all();
        $this->itemPhoto = null;
        $this->dispatch('scroll-to-edit-form', id: 'item-edit-form', focus: 'item-name');
    }

    public function saveItem(): void
    {
        $data = $this->validate([
            'itemForm.category_id' => ['required', 'exists:categories,id'],
            'itemForm.branch_id' => ['nullable', 'exists:branches,id'],
            'itemForm.name' => ['required', 'string', 'max:120'],
            'itemForm.description' => ['nullable', 'string', 'max:2000'],
            'itemForm.base_price' => ['required', 'numeric', 'min:0'],
            'itemForm.cost_price' => ['nullable', 'numeric', 'min:0'],
            'itemForm.is_available' => ['boolean'],
            'itemForm.is_featured' => ['boolean'],
            'itemForm.is_spicy' => ['boolean'],
            'itemForm.is_vegetarian' => ['boolean'],
            'itemForm.prep_time_minutes' => ['integer', 'min:1', 'max:180'],
            'itemForm.sort_order' => ['integer', 'min:0'],
            'itemForm.allergens' => ['nullable', 'string'],
            'itemForm.nutrition_calories' => ['nullable', 'integer', 'min:0'],
            'variantRows.*.name' => ['nullable', 'string', 'max:60'],
            'variantRows.*.price' => ['nullable', 'numeric', 'min:0'],
            'selectedAddonGroups.*' => ['exists:addon_groups,id'],
            'itemPhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $f = $data['itemForm'];
        $attrs = [
            'category_id' => $f['category_id'], 'branch_id' => $f['branch_id'] ?: null,
            'name' => $f['name'], 'description' => $f['description'] ?: null,
            'base_price_minor' => (int) round((float) $f['base_price'] * 100),
            'cost_price_minor' => $f['cost_price'] !== '' && $f['cost_price'] !== null ? (int) round((float) $f['cost_price'] * 100) : null,
            'is_available' => (bool) ($f['is_available'] ?? false),
            'is_featured' => (bool) ($f['is_featured'] ?? false),
            'is_spicy' => (bool) ($f['is_spicy'] ?? false),
            'is_vegetarian' => (bool) ($f['is_vegetarian'] ?? false),
            'prep_time_minutes' => (int) $f['prep_time_minutes'],
            'sort_order' => (int) $f['sort_order'],
            'allergens' => $f['allergens'] !== '' ? array_map('trim', explode(',', $f['allergens'])) : null,
            'nutrition' => $f['nutrition_calories'] !== '' ? ['calories' => (int) $f['nutrition_calories']] : null,
        ];

        if ($this->editingItemId !== null) {
            $item = Item::findOrFail($this->editingItemId);
            Gate::authorize('update', $item);
            $item->update($attrs);
        } else {
            Gate::authorize('create', Item::class);
            $attrs['slug'] = Str::slug($f['name']);
            $item = Item::create($attrs);
            $this->editingItemId = $item->id;
        }

        // Variants: replace the set wholesale (simple, auditable, few rows).
        $item->variants()->delete();
        foreach ($data['variantRows'] as $row) {
            if (($row['name'] ?? '') === '' || ($row['price'] ?? '') === '') {
                continue;
            }
            ItemVariant::create(['item_id' => $item->id, 'name' => $row['name'], 'price_minor' => (int) round((float) $row['price'] * 100)]);
        }
        $item->addonGroups()->sync($data['selectedAddonGroups'] ?? []);

        if ($this->itemPhoto !== null) {
            $this->saveItemPhoto($item);
        }

        $this->notice = "Saved “{$item->name}”.";
        $this->resetItemForm();
    }

    /**
     * Store an uploaded photo as the item's approved image, replacing any
     * previously approved one (same rule as approving in Image Studio).
     */
    private function saveItemPhoto(Item $item): void
    {
        $item->images()->where('status', 'approved')->update(['status' => 'rejected']);

        $image = ItemImage::create([
            'item_id' => $item->id,
            'type' => 'uploaded',
            'angle' => 0,
            'status' => 'approved',
            'provider' => 'upload',
            'created_by' => auth()->id(),
        ]);

        $image->addMedia($this->itemPhoto->getRealPath())
            ->usingFileName($item->slug.'-'.$image->id.'.'.$this->itemPhoto->getClientOriginalExtension())
            ->toMediaCollection('image');
    }

    public function toggleAvailability(int $id): void
    {
        $item = Item::findOrFail($id);
        Gate::authorize('update', $item);
        $item->update(['is_available' => ! $item->is_available]);
    }

    public function deleteItem(int $id): void
    {
        $item = Item::findOrFail($id);
        Gate::authorize('delete', $item);
        $item->delete();
        $this->notice = "Deleted “{$item->name}”.";
    }

    public function moveItem(int $id, int $direction): void
    {
        $item = Item::findOrFail($id);
        Gate::authorize('update', $item);
        $item->update(['sort_order' => max(0, $item->sort_order + $direction)]);
    }

    // ---- Categories ------------------------------------------------------

    public function editCategory(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->editingCategoryId = $category->id;
        $this->categoryForm = ['name' => $category->name, 'description' => $category->description ?? '', 'sort_order' => $category->sort_order, 'is_active' => $category->is_active];
    }

    public function saveCategory(): void
    {
        $data = $this->validate([
            'categoryForm.name' => ['required', 'string', 'max:80'],
            'categoryForm.description' => ['nullable', 'string', 'max:500'],
            'categoryForm.sort_order' => ['integer', 'min:0'],
        ]);
        $f = $data['categoryForm'];
        if ($this->editingCategoryId !== null) {
            Category::findOrFail($this->editingCategoryId)->update([
                'name' => $f['name'], 'description' => $f['description'] ?: null,
                'sort_order' => $f['sort_order'], 'is_active' => (bool) ($f['is_active'] ?? true),
            ]);
        } else {
            Category::create(['name' => $f['name'], 'slug' => Str::slug($f['name']), 'description' => $f['description'] ?: null, 'sort_order' => $f['sort_order'], 'is_active' => true]);
        }
        $this->editingCategoryId = null;
        $this->categoryForm = [];
        $this->notice = 'Category saved.';
    }

    public function deleteCategory(int $id): void
    {
        $category = Category::findOrFail($id);
        if ($category->items()->count() > 0) {
            $this->notice = 'Cannot delete a category that still has items. Move them first.';

            return;
        }
        $category->delete();
        $this->notice = 'Category deleted.';
    }

    // ---- Combos ----------------------------------------------------------

    public function saveCombo(): void
    {
        $data = $this->validate([
            'comboForm.name' => ['required', 'string', 'max:120'],
            'comboForm.price' => ['required', 'numeric', 'min:0'],
            'comboForm.description' => ['nullable', 'string', 'max:1000'],
            'comboForm.starts_at' => ['nullable', 'date'],
            'comboForm.ends_at' => ['nullable', 'date', 'after_or_equal:comboForm.starts_at'],
            'comboItems.*.item_id' => ['required', 'exists:items,id'],
            'comboItems.*.quantity' => ['integer', 'min:1', 'max:10'],
        ]);
        $f = $data['comboForm'];
        $combo = Combo::updateOrCreate(
            ['id' => $this->editingComboId],
            ['name' => $f['name'], 'slug' => Str::slug($f['name']), 'description' => ($f['description'] ?? null) ?: null,
                'price_minor' => (int) round((float) $f['price'] * 100), 'is_available' => true,
                'starts_at' => ($f['starts_at'] ?? null) ?: null, 'ends_at' => ($f['ends_at'] ?? null) ?: null],
        );
        $combo->comboItems()->delete();
        foreach ($data['comboItems'] as $row) {
            $combo->comboItems()->create(['item_id' => $row['item_id'], 'quantity' => $row['quantity']]);
        }
        $this->editingComboId = null;
        $this->comboForm = [];
        $this->comboItems = [['item_id' => '', 'quantity' => 1]];
        $this->notice = "Combo “{$combo->name}” saved.";
    }

    // ---- CSV import / export ---------------------------------------------

    public function exportCsv()
    {
        Gate::authorize('viewAny', Item::class);
        $items = Item::with('category')->orderBy('category_id')->orderBy('sort_order')->get();
        $csv = "name,category,description,base_price,cost_price,is_available,is_featured,is_spicy,is_vegetarian,prep_time_minutes,sort_order,allergens\n";
        foreach ($items as $item) {
            $csv .= implode(',', [
                '"'.str_replace('"', '""', $item->name).'"',
                '"'.str_replace('"', '""', $item->category?->name ?? '').'"',
                '"'.str_replace('"', '""', $item->description ?? '').'"',
                $item->base_price_minor / 100,
                $item->cost_price_minor !== null ? $item->cost_price_minor / 100 : '',
                $item->is_available ? '1' : '0',
                $item->is_featured ? '1' : '0',
                $item->is_spicy ? '1' : '0',
                $item->is_vegetarian ? '1' : '0',
                $item->prep_time_minutes,
                $item->sort_order,
                '"'.implode(';', $item->allergens ?? []).'"',
            ])."\n";
        }

        return response()->streamDownload(fn () => print $csv, 'predictchain-menu-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function importCsv(): void
    {
        $this->validate(['importFile' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        Gate::authorize('create', Item::class);

        $path = $this->importFile->getRealPath();
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $imported = $skipped = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $data = array_combine($header, $row);
            if ($data === false || empty($data['name']) || empty($data['category'])) {
                $skipped++;

                continue;
            }
            $category = Category::firstOrCreate(['slug' => Str::slug($data['category'])], ['name' => $data['category']]);
            Item::updateOrCreate(
                ['slug' => Str::slug($data['name'])],
                ['category_id' => $category->id, 'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'base_price_minor' => (int) round((float) ($data['base_price'] ?? 0) * 100),
                    'cost_price_minor' => ($data['cost_price'] ?? '') !== '' ? (int) round((float) $data['cost_price'] * 100) : null,
                    'is_available' => ($data['is_available'] ?? '1') === '1',
                    'is_featured' => ($data['is_featured'] ?? '0') === '1',
                    'is_spicy' => ($data['is_spicy'] ?? '0') === '1',
                    'is_vegetarian' => ($data['is_vegetarian'] ?? '0') === '1',
                    'prep_time_minutes' => (int) ($data['prep_time_minutes'] ?? 15),
                    'sort_order' => (int) ($data['sort_order'] ?? 0),
                    'allergens' => ($data['allergens'] ?? '') !== '' ? explode(';', $data['allergens']) : null],
            );
            $imported++;
        }
        fclose($handle);
        $this->notice = "Imported {$imported} items, skipped {$skipped} rows.";
    }

    public function render()
    {
        $items = Item::with(['category', 'variants'])
            ->when($this->search, fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->categoryFilter, fn ($q) => $q->where('category_id', $this->categoryFilter))
            ->orderBy($this->sortBy, $this->sortDir)
            ->paginate(15);

        return view('livewire.admin.menu-manager', [
            'items' => $items,
            'categories' => Category::orderBy('sort_order')->get(),
            'combos' => Combo::with('comboItems.item')->orderBy('sort_order')->get(),
            'addonGroups' => AddonGroup::with('addons')->orderBy('name')->get(),
            'allItems' => Item::orderBy('name')->get(['id', 'name']),
            'canSeeCost' => auth()->user()?->can('viewCostPrice', Item::class) ?? false,
            'currentPhotoUrl' => $this->editingItemId !== null
                ? Item::find($this->editingItemId)?->approvedImage()?->getFirstMediaUrl('image')
                : null,
        ]);
    }
}
