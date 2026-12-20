<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Addon;
use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\Promotion;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;

/**
 * The cart lives in the session and stores *choices only* — item,
 * variant, add-on ids, removed ingredients, note, quantity. Prices are
 * never stored: pricedLines() re-reads the database and re-prices every
 * line through PricingService, so a price change or an item going
 * unavailable is caught before checkout, not after payment.
 *
 * Merge on login: the session survives authentication, so a guest cart
 * is still there after sign-in. mergeOnLogin() only has to dedupe lines
 * that now describe the same configuration and prune dead ones.
 */
final class CartService
{
    public const SESSION_KEY = 'predictchain.cart.v1';

    public const MAX_LINES = 30;

    public const MAX_QTY_PER_LINE = 20;

    public function __construct(private readonly PricingService $pricing) {}

    /** @return array<int, array{key:string, item_id:int, variant_id:?int, addon_ids:int[], removed:string[], note:?string, qty:int}> */
    public function lines(): array
    {
        return array_values(Session::get(self::SESSION_KEY, []));
    }

    public function count(): int
    {
        return array_sum(array_column($this->lines(), 'qty'));
    }

    public function isEmpty(): bool
    {
        return $this->lines() === [];
    }

    public static function lineKey(int $itemId, ?int $variantId, array $addonIds, array $removed, ?string $note): string
    {
        sort($addonIds);
        sort($removed);

        return md5(json_encode([$itemId, $variantId, $addonIds, $removed, $note], JSON_THROW_ON_ERROR));
    }

    /**
     * Add a configured item.
     *
     * @throws ModelNotFoundException when the item or variant does not exist (findOrFail).
     * @throws \InvalidArgumentException when a selected add-on is unavailable, or the cart already holds the maximum number of lines.
     */
    public function add(int $itemId, ?int $variantId, array $addonIds, array $removed, ?string $note, int $qty): string
    {
        $item = Item::query()->available()->findOrFail($itemId);
        $variant = null;
        if ($variantId !== null) {
            $variant = ItemVariant::query()->available()->where('item_id', $item->id)->findOrFail($variantId);
        }
        $addons = Addon::query()->available()->whereIn('id', $addonIds)->get();
        if ($addons->count() !== count(array_unique($addonIds))) {
            throw new \InvalidArgumentException('One of the selected add-ons is unavailable.');
        }

        $qty = max(1, min(self::MAX_QTY_PER_LINE, $qty));
        $key = self::lineKey($item->id, $variant?->id, $addonIds, $removed, $note);
        $cart = Session::get(self::SESSION_KEY, []);

        if (isset($cart[$key])) {
            $cart[$key]['qty'] = min(self::MAX_QTY_PER_LINE, $cart[$key]['qty'] + $qty);
        } else {
            if (count($cart) >= self::MAX_LINES) {
                throw new \InvalidArgumentException('Your cart already has the maximum of '.self::MAX_LINES.' different items.');
            }
            $cart[$key] = [
                'key' => $key,
                'item_id' => $item->id,
                'variant_id' => $variant?->id,
                'addon_ids' => array_values(array_unique($addonIds)),
                'removed' => array_values($removed),
                'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 200) : null,
                'qty' => $qty,
            ];
        }

        Session::put(self::SESSION_KEY, $cart);

        return $key;
    }

    public function updateQty(string $key, int $qty): void
    {
        $cart = Session::get(self::SESSION_KEY, []);
        if (! isset($cart[$key])) {
            return;
        }
        if ($qty <= 0) {
            unset($cart[$key]);
        } else {
            $cart[$key]['qty'] = min(self::MAX_QTY_PER_LINE, $qty);
        }
        Session::put(self::SESSION_KEY, $cart);
    }

    public function remove(string $key): void
    {
        $cart = Session::get(self::SESSION_KEY, []);
        unset($cart[$key]);
        Session::put(self::SESSION_KEY, $cart);
    }

    public function clear(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /**
     * Lines enriched with live models and server-computed prices. Lines
     * whose item/variant/add-on went unavailable are dropped and the
     * session is rewritten, so checkout can never price a dead line.
     *
     * @return array<int, array{key:string, item:Item, variant:?ItemVariant, addons:Collection<int,Addon>, removed:string[], note:?string, qty:int, unit_price_minor:int, line_total_minor:int}>
     */
    public function pricedLines(): array
    {
        $cart = Session::get(self::SESSION_KEY, []);
        $priced = [];
        $changed = false;

        foreach ($cart as $key => $line) {
            $item = Item::query()->available()->with('category')->find($line['item_id']);
            $variant = $line['variant_id'] !== null
                ? ItemVariant::query()->available()->where('item_id', $line['item_id'])->find($line['variant_id'])
                : null;
            $addons = Addon::query()->available()->whereIn('id', $line['addon_ids'] ?? [])->get();

            if ($item === null || ($line['variant_id'] !== null && $variant === null)) {
                unset($cart[$key]);
                $changed = true;

                continue;
            }

            $priced[] = [
                'key' => $key,
                'item' => $item,
                'variant' => $variant,
                'addons' => $addons,
                'removed' => $line['removed'] ?? [],
                'note' => $line['note'] ?? null,
                'qty' => (int) $line['qty'],
                'unit_price_minor' => $this->pricing->lineUnitPrice($item, $variant, $addons),
                'line_total_minor' => $this->pricing->lineTotal($item, $variant, $addons, (int) $line['qty']),
            ];
        }

        if ($changed) {
            Session::put(self::SESSION_KEY, $cart);
        }

        return $priced;
    }

    /** @return array{subtotal_minor:int, discount_minor:int, service_charge_minor:int, tax_minor:int, delivery_fee_minor:int, total_minor:int} */
    public function totals(?Branch $branch, ?Promotion $promotion, string $fulfillment, int $deliveryFeeMinor): array
    {
        return $this->pricing->totals($this->pricedLines(), $branch, $promotion, $fulfillment, $deliveryFeeMinor);
    }

    public function mergeOnLogin(): void
    {
        // The cart is session-bound, so it survives login untouched. All
        // that remains is collapsing duplicate configurations (same item /
        // variant / add-ons / note) into one line and pruning dead lines.
        $cart = Session::get(self::SESSION_KEY, []);
        $merged = [];
        foreach ($cart as $line) {
            $key = self::lineKey(
                (int) $line['item_id'],
                $line['variant_id'] !== null ? (int) $line['variant_id'] : null,
                $line['addon_ids'] ?? [],
                $line['removed'] ?? [],
                $line['note'] ?? null,
            );
            if (isset($merged[$key])) {
                $merged[$key]['qty'] = min(self::MAX_QTY_PER_LINE, $merged[$key]['qty'] + (int) $line['qty']);
            } else {
                $line['key'] = $key;
                $merged[$key] = $line;
            }
        }
        Session::put(self::SESSION_KEY, $merged);
        $this->pricedLines(); // prunes anything that went unavailable
    }
}
