<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Models\Category;
use App\Models\Item;
use App\Services\CartService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Public menu: category tabs, search, dietary filters, sticky category
 * nav (in the Blade view). Prices shown here come from the database;
 * adding to the cart re-prices server-side in CartService.
 */
class MenuBrowser extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = 'all';

    #[Url]
    public string $filter = 'all'; // all | vegetarian | spicy | featured

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function selectCategory(string $slug): void
    {
        $this->category = $slug;
        $this->resetPage();
    }

    /**
     * One-tap add for simple items. Items with sizes or add-ons open the
     * customizer instead — a tap must never silently pick a size for the
     * customer.
     */
    public function quickAdd(int $itemId, CartService $cart): void
    {
        $item = Item::query()->available()
            ->with(['variants', 'addonGroups'])
            ->findOrFail($itemId);

        if ($item->variants->isNotEmpty() || $item->addonGroups->isNotEmpty()) {
            $this->dispatch('open-customizer', itemId: $item->id);

            return;
        }

        $cart->add($item->id, null, [], [], null, 1);
        $this->dispatch('cart-updated');
        $this->dispatch('cart-added', image: $this->imageUrl($item));
    }

    public function imageUrl(Item $item): string
    {
        $image = $item->images
            ->where('status', 'approved')
            ->sortBy('angle')
            ->first();

        return $image?->getFirstMediaUrl('image') ?: asset('images/placeholder.svg');
    }

    public function render(): View
    {
        $branchId = (int) config('predictchain.default_branch_id', 1);

        $categories = Category::query()->active()
            ->withCount(['items' => fn ($q) => $q->available()->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))])
            ->orderBy('sort_order')
            ->get();

        $items = Item::query()->available()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->when($this->category !== 'all', fn ($q) => $q->whereHas('category', fn ($q) => $q->where('slug', $this->category)))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$this->search.'%')
                ->orWhere('description', 'like', '%'.$this->search.'%')))
            ->when($this->filter === 'vegetarian', fn ($q) => $q->where('is_vegetarian', true))
            ->when($this->filter === 'spicy', fn ($q) => $q->where('is_spicy', true))
            ->when($this->filter === 'featured', fn ($q) => $q->where('is_featured', true))
            ->with(['category', 'images' => fn ($q) => $q->approved()->orderBy('angle'), 'images.media'])
            ->orderBy('category_id')
            ->orderBy('sort_order')
            ->paginate(24);

        return view('livewire.public.menu-browser', [
            'categories' => $categories,
            'items' => $items,
        ]);
    }
}
