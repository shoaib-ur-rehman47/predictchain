<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Models\Branch;
use App\Services\CartService;
use App\Services\PromoService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Slide-over cart. All money shown here is computed server-side from
 * the session cart on every render — the browser never sends a total.
 */
class CartDrawer extends Component
{
    public bool $open = false;

    public string $fulfillment = 'delivery';

    public string $promoCode = '';

    public ?string $promoError = null;

    #[On('cart-updated')]
    public function refresh(): void {}

    #[On('open-cart')]
    public function openDrawer(): void
    {
        $this->open = true;
    }

    public function closeDrawer(): void
    {
        $this->open = false;
    }

    public function updatedFulfillment(): void
    {
        session(['predictchain.fulfillment' => $this->fulfillment]);
    }

    public function updateQty(string $key, int $qty, CartService $cart): void
    {
        $cart->updateQty($key, $qty);
        $this->dispatch('cart-updated');
    }

    public function removeLine(string $key, CartService $cart): void
    {
        $cart->remove($key);
        $this->dispatch('cart-updated');
    }

    public function applyPromo(CartService $cart, PromoService $promos): void
    {
        $this->promoError = null;
        $code = mb_strtoupper(trim($this->promoCode));
        if ($code === '') {
            return;
        }

        $subtotal = $this->pricing($cart)['subtotal_minor'];
        $promotion = $promos->findValid($code, $subtotal, null);
        if ($promotion === null) {
            $this->promoError = 'That code does not work for this cart. Check the spelling or the minimum order.';

            return;
        }

        session(['predictchain.promo_code' => $code]);
        $this->promoCode = $code;
    }

    public function removePromo(): void
    {
        session()->forget('predictchain.promo_code');
        $this->promoCode = '';
        $this->promoError = null;
    }

    #[Computed]
    public function lines(): array
    {
        return app(CartService::class)->pricedLines();
    }

    #[Computed]
    public function branch(): Branch
    {
        $branchId = (int) session('predictchain.branch_id', config('predictchain.default_branch_id', 1));

        return Branch::query()->find($branchId) ?? Branch::query()->active()->firstOrFail();
    }

    #[Computed]
    public function pricing(): array
    {
        $cart = app(CartService::class);
        $promotion = null;
        $code = session('predictchain.promo_code');
        if (is_string($code) && $code !== '') {
            $promotion = app(PromoService::class)->findValid(
                $code,
                $this->pricingSubtotal($cart),
                null,
            );
        }

        return $cart->totals(
            $this->branch,
            $promotion,
            $this->fulfillment,
            $this->deliveryFee(),
        );
    }

    public function render(): View
    {
        return view('livewire.public.cart-drawer');
    }

    private function pricingSubtotal(CartService $cart): int
    {
        return array_sum(array_column($cart->pricedLines(), 'line_total_minor'));
    }

    private function deliveryFee(): int
    {
        if ($this->fulfillment !== 'delivery') {
            return 0;
        }

        return $this->branch->deliveryZones()->active()->orderBy('fee_minor')->first()?->fee_minor
            ?? (int) config('predictchain.delivery.default_fee_minor', 15000);
    }
}
