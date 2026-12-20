<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Models\Addon;
use App\Models\Item;
use App\Services\CartService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Item customizer: size, add-ons (with per-group min/max), remove
 * ingredients, special note, quantity — plus the tap/drag rotate view
 * over the item's approved angle images. The price shown is computed
 * server-side on every render.
 */
class ItemCustomizer extends Component
{
    public bool $open = false;

    public ?Item $item = null;

    public ?int $variantId = null;

    /** @var array<int, int[]> group id => addon ids */
    public array $selectedAddons = [];

    /** @var string[] quick-chip removals, e.g. onion, pickles */
    public array $removedChips = [];

    public string $removedText = '';

    public string $note = '';

    public int $qty = 1;

    public int $frame = 0;

    public ?string $error = null;

    public const REMOVABLE_CHIPS = ['Onion', 'Tomato', 'Lettuce', 'Pickles', 'Jalapeño', 'Cheese', 'Mayo', 'Ketchup'];

    #[On('open-customizer')]
    public function load(int $itemId): void
    {
        $this->reset(['variantId', 'selectedAddons', 'removedChips', 'removedText', 'note', 'error', 'frame']);
        $this->qty = 1;
        $this->item = Item::query()->available()
            ->with([
                'variants' => fn ($q) => $q->available()->orderBy('sort_order'),
                'addonGroups' => fn ($q) => $q->orderBy('name'),
                'addonGroups.addons' => fn ($q) => $q->available()->orderBy('name'),
                'images' => fn ($q) => $q->approved()->orderBy('angle'),
                'images.media',
            ])
            ->findOrFail($itemId);

        $this->variantId = $this->item->variants->first()?->id;
        foreach ($this->item->addonGroups as $group) {
            $this->selectedAddons[$group->id] = [];
        }
        $this->open = true;
    }

    public function close(): void
    {
        $this->open = false;
        $this->item = null;
    }

    public function toggleAddon(int $groupId, int $addonId): void
    {
        $selected = $this->selectedAddons[$groupId] ?? [];
        $group = $this->item?->addonGroups->firstWhere('id', $groupId);
        if (in_array($addonId, $selected, true)) {
            $this->selectedAddons[$groupId] = array_values(array_diff($selected, [$addonId]));
        } elseif ($group !== null && count($selected) < $group->max_select) {
            $this->selectedAddons[$groupId] = [...$selected, $addonId];
        }
    }

    public function toggleRemoved(string $chip): void
    {
        $this->removedChips = in_array($chip, $this->removedChips, true)
            ? array_values(array_diff($this->removedChips, [$chip]))
            : [...$this->removedChips, $chip];
    }

    public function incrementQty(): void
    {
        $this->qty = min(CartService::MAX_QTY_PER_LINE, $this->qty + 1);
    }

    public function decrementQty(): void
    {
        $this->qty = max(1, $this->qty - 1);
    }

    public function nextFrame(): void
    {
        $count = count($this->frames());
        if ($count > 1) {
            $this->frame = ($this->frame + 1) % $count;
        }
    }

    public function prevFrame(): void
    {
        $count = count($this->frames());
        if ($count > 1) {
            $this->frame = ($this->frame - 1 + $count) % $count;
        }
    }

    /** @return list<string> image urls, one per approved angle (placeholder when none) */
    public function frames(): array
    {
        if ($this->item === null) {
            return [];
        }
        $urls = $this->item->images
            ->map(fn ($image) => $image->getFirstMediaUrl('image'))
            ->filter()
            ->values()
            ->all();

        return $urls !== [] ? $urls : [asset('images/placeholder.svg')];
    }

    /** @return string[] */
    public function removedIngredients(): array
    {
        $fromText = array_filter(array_map(
            static fn (string $part): string => trim($part),
            explode(',', $this->removedText),
        ));

        return array_values(array_unique([...$this->removedChips, ...$fromText]));
    }

    #[Computed]
    public function unitPrice(): int
    {
        $pricing = app(PricingService::class);
        if ($this->item === null) {
            return 0;
        }
        $variant = $this->item->variants->firstWhere('id', $this->variantId);
        $addons = $this->selectedAddonsList();

        return $pricing->lineUnitPrice($this->item, $variant, $addons);
    }

    public function addToCart(CartService $cart, PricingService $pricing): void
    {
        $this->error = null;
        if ($this->item === null) {
            return;
        }

        foreach ($this->item->addonGroups as $group) {
            $count = count($this->selectedAddons[$group->id] ?? []);
            if ($group->is_required && $count < $group->min_select) {
                $this->error = 'Pick at least '.$group->min_select.' from “'.$group->name.'”.';

                return;
            }
        }

        $addonIds = $this->selectedAddonsList()->pluck('id')->all();
        $cart->add(
            $this->item->id,
            $this->variantId,
            $addonIds,
            $this->removedIngredients(),
            $this->note !== '' ? $this->note : null,
            $this->qty,
        );

        $this->dispatch('cart-updated');
        $this->dispatch('cart-added', image: $this->frames()[$this->frame] ?? asset('images/placeholder.svg'));
        $this->dispatch('open-cart');
        $this->close();
    }

    public function render(): View
    {
        return view('livewire.public.item-customizer');
    }

    /** @return Collection<int, Addon> */
    private function selectedAddonsList(): Collection
    {
        if ($this->item === null) {
            return collect();
        }
        $ids = [];
        foreach ($this->selectedAddons as $groupIds) {
            array_push($ids, ...$groupIds);
        }

        return $this->item->addonGroups
            ->flatMap(fn ($group) => $group->addons)
            ->whereIn('id', $ids)
            ->values();
    }
}
