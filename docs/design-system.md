# PredictChain — Design System

> **Decide once, document first.** Every screen follows this document. If a
> design choice is not in here, it does not go on a page until it is added
> here.

## 1. Visual direction

**Dark luxury, fine-dining warmth.** Think a candlelit dining room, not a
takeaway poster: a near-black warm page, one amber accent doing the talking,
thin gold hairlines instead of thick outlines, soft shadows instead of hard
blocks, generous spacing, and an elegant serif doing the seducing while a
clean grotesque stays quiet underneath. The food photography carries the
appetite; the chrome stays dark, thin, and out of the way.

Reference language (adapted, not copied): a near-black landing page with a
large round hero dish, warm amber display type with an italic accent word,
signature-collection cards with thin gold borders, a story section with
stats, and a dark footer. PredictChain keeps its own name, prices, copy, and
imagery — only the visual language carries over.

- **Not this:** flat poster colours, thick charcoal outlines, hard offset
  shadows, condensed all-caps display type everywhere, purple-to-blue
  gradients, glassmorphism, identical rounded cards in a grid, centred
  hero + three icons + testimonial carousel, emoji as icons, stock-photo
  grids, vague copy ("delicious food made with love").
- **This:** one oversized round food crop, a thin gold rule under an
  eyebrow kicker, a serif headline with one amber italic word, signature
  cards on a raised dark surface with a hairline gold border and a soft
  shadow, a pill-shaped amber primary button, sections that change rhythm
  (asymmetric hero, collection grid, story + stats, dark footer).

### Old → new mapping

| Old (street-food poster) | New (dark luxury) |
|---|---|
| Cream page `#FFF6E9` | Near-black page, ink `#0B0908` |
| Charcoal text/outlines `#1C1A17` | Cream text `#F3E9D7`, gold hairlines `#C9A35C` |
| Red `#E63B2E` primary | Amber `#E08A2E` primary (ink text on it) |
| Mustard `#FFC53D` bands/badges | Gold `#C9A35C` borders, secondary accent |
| Anton condensed display, all caps | Playfair Display serif, sentence case |
| Archivo body | Jost body |
| Hard offset shadows (`4px 4px 0`) | Soft layered shadows, no offset blocks |
| 3px charcoal outlines, square corners | 1px gold/25 borders, `0.75rem` card radius, pill buttons |
| Paper cards `#FFFDF8` | Dark surface cards `#1E1815` |

## 2. Palette (dark only — no gradients)

| Token | Hex | Use |
|---|---|---|
| `ink` | `#0B0908` | Page background; text on amber/gold/cream |
| `coal` | `#161210` | Raised dark surface (header, drawer, footer band) |
| `surface` | `#1E1815` | Card and input background |
| `amber` | `#E08A2E` | Primary accent: actions, prices, active states |
| `amber-dark` | `#B26F1E` | Amber hover state |
| `gold` | `#C9A35C` | Thin borders, hairlines, secondary accent |
| `gold-dark` | `#A9853F` | Gold hover state |
| `cream` | `#F3E9D7` | Primary text on dark |
| `muted` | `#A89A86` | Secondary text on dark |
| `muted-dark` | `#6B5D4C` | Secondary text on LIGHT surfaces only (legacy staff/admin) |
| `leaf` | `#2B6D2F` | Veg / available / success (with cream text) |
| `leaf-bright` | `#7CC47F` | Leaf *text* on dark surfaces |
| `chilli` | `#C62828` | Error red (with cream text; borders, filled badges) |
| `chilli-bright` | `#EF8A7A` | Error *text* on dark surfaces |

Contrast (WCAG AA, on dark): cream on ink 16.5:1; cream on surface
14.9:1; muted on surface 6.5:1; muted on ink 7.2:1; ink on amber 7.4:1;
ink on gold 8.4:1; amber on surface 6.7:1; gold on surface 7.6:1; cream
on leaf 5.3:1; cream on chilli 4.7:1. Amber and gold are never used as a
text colour on a light background, and cream text is never placed on
amber or gold (2.2:1 / 2.0:1) — see the legacy guards in §4.

### Legacy token aliases

Staff / admin / POS / kitchen / sales / rider views were written for the
old light theme and still use the `predictchain-*` names. The aliases below
are defined in `resources/css/app.css` and keep those views working
without edits. The views agent styles new public work against the new
names; the aliases exist only for legacy views.

| Legacy token | Now resolves to | Old value |
|---|---|---|
| `predictchain-red` | amber `#E08A2E` | `#E63B2E` |
| `predictchain-red-dark` | amber-dark `#B26F1E` | `#B92A20` |
| `predictchain-mustard` | gold `#C9A35C` | `#FFC53D` |
| `predictchain-charcoal` | ink `#0B0908` | `#1C1A17` |
| `predictchain-cream` | cream `#F3E9D7` | `#FFF6E9` |
| `predictchain-paper` | surface `#1E1815` (now a DARK surface) | `#FFFDF8` |
| `predictchain-leaf` | leaf `#2B6D2F` (darkened so cream text passes AA) | `#2E7D32` |
| `predictchain-chilli` | chilli `#C62828` | `#C62828` |

Because a token is one colour in every context, the remap alone cannot
fix every legacy pairing. `resources/css/app.css` ends with a
**Legacy contrast guards** block (`@layer utilities`) that corrects the
pairings that would otherwise go unreadable — no view file is edited:

- `bg-predictchain-cream` → ink text; `bg-predictchain-paper` → cream text;
  `bg-predictchain-mustard` → ink text; `bg-predictchain-red` → ink text
  (`!important`, because views also use `!text-predictchain-cream` there);
  `bg-predictchain-charcoal` → cream text.
- Ink text (`text-predictchain-charcoal` and its `/50`–`/80` variants)
  inside a dark `.card-hard` / `bg-predictchain-paper` / `bg-predictchain-charcoal`
  surface flips to cream at the same opacity; inside gold/amber surfaces
  it stays ink.
- Leaf/chilli text on dark surfaces uses the bright variants.
- Ink borders on dark surfaces become a faint gold line
  (`border-predictchain-charcoal` → gold/35, `/10` → cream/12).
- `.btn-ghost` (cream text by default) gets ink text on the legacy light
  staff/admin pages (`body.bg-predictchain-cream`) and inside cream/gold
  containers; `.label-hard` gets `muted-dark` on cream and ink on
  gold/red; `.skeleton` gets an ink tint on light pages.

Verified legacy contexts (2026-12-08): admin layout body is
`bg-predictchain-cream text-predictchain-charcoal` (cream page, ink text —
readable); staff layout body the same; admin sidebar is
`bg-predictchain-charcoal text-predictchain-cream` (ink, cream text — readable);
active nav `bg-predictchain-mustard text-predictchain-charcoal` (gold, ink —
readable). `.card-hard` now sets cream text itself, so card content
inherits correctly, and the guards cover the explicit
`text-predictchain-charcoal/60|70` secondary text inside cards (92 uses).

Known pre-existing gaps (not introduced by this remap, flagged for the
views agent — fixing them needs view edits, not tokens):

- `text-predictchain-charcoal/60|70` on the *light* admin pages is ~2.3–2.9:1
  (muted meta text never passed AA at small sizes, old theme included);
  the remap does not worsen it (ink is darker than the old charcoal).
- `text-predictchain-chilli` / `text-predictchain-leaf` written as loose text on
  the *dark* public pages (order-tracker and contact-form errors,
  checkout branch-closed notice, "You save" line) is ~3.0:1 — those need
  `chilli-bright` / `leaf-bright` when the views are restyled.
- `text-predictchain-charcoal/80` in `section-heading` / `empty-state` /
  `pos/table` sits on dark public backgrounds until those views are
  restyled (inside `.card-hard` / `bg-predictchain-paper` it is already
  guarded).
- Chart.js colours in the admin dashboard are hard-coded hex in the
  view's inline script (`#E63B2E` bars, `#666` default tick labels);
  tick labels are faint on the dark card until that script is updated.

## 3. Type

Self-hosted via `@fontsource` (no Google Fonts CDN call at runtime).
Anton and Archivo were **removed** (see below) — nothing else referenced
them; `resources/css/app.css` was the only importer.

- **Display:** Playfair Display (400/500/600/700) — headlines, prices,
  section numbers, sticker labels. Sentence case for hero/headlines
  (one amber italic word for the accent, as in the reference); uppercase
  reserved for kickers, labels, and buttons. Tight leading (1.05).
- **Text:** Jost (400/500/600/700) — body, labels, buttons, prices in
  running text.

Type scale (Tailwind tokens in `resources/css/app.css`):

| Step | Size / leading | Use |
|---|---|---|
| `display` | `clamp(2.75rem, 8vw, 5.5rem) / 1.05` | Hero headline only (Playfair 600) |
| `h1` | `clamp(2.25rem, 5vw, 3.75rem) / 1.1` | Page titles |
| `h2` | `clamp(1.75rem, 3.5vw, 2.5rem) / 1.15` | Section titles |
| `h3` | `1.25rem / 1.25` | Card titles, item names |
| `body` | `1rem / 1.6` | Body copy |
| `small` | `0.875rem / 1.5` | Meta, nutrition, captions |
| `price` | Playfair 600 `1.5rem / 1` | Menu prices |

Rules: display type is sentence case, never all-caps for headlines; body
copy is sentence case; never set body copy in Playfair; never use Inter,
Roboto, Anton, or Archivo.

### Fonts added / removed

- Added: `@fontsource/playfair-display` (400/500/600/700),
  `@fontsource/jost` (400/500/600/700), imported at the top of
  `resources/css/app.css`.
- Removed: `@fontsource/anton`, `@fontsource/archivo` — removed from
  `package.json` as well as from `app.css`, so nothing dangles. The old
  poster type is gone by design; the only cost is that any view still
  naming Anton/Archivo directly (none found — only `app.css` referenced
  them) would fall back to the system stack.

## 4. Tokens (Tailwind 4 `@theme`, see `resources/css/app.css`)

- **Colours:** `--color-ink/coal/surface/amber/amber-dark/gold/gold-dark/
  cream/muted/muted-dark/leaf/leaf-bright/chilli/chilli-bright` plus the
  `predictchain-*` legacy aliases in §2.
- **Fonts:** `--font-display: "Playfair Display", Georgia, serif`;
  `--font-sans: "Jost", system-ui, sans-serif`.
- **Radius:** `0.75rem` (`--radius-card`, utility `rounded-card`) for
  cards; `9999px` (pill) for buttons, chips, stickers, price tags.
- **Shadows (soft, never offset blocks):** the `--shadow-hard*` names are
  kept so existing utilities keep working, but redefined as soft layered
  shadows, e.g. `--shadow-hard: 0 4px 16px rgb(0 0 0 / 0.45),
  0 1px 4px rgb(0 0 0 / 0.4)`; `--shadow-hard-red` is now a soft amber
  glow. Every card carries one; hover lifts by translating `-2px` and
  growing to `--shadow-hard-lg`.
- **Borders:** `1px solid` gold at 25% (cards) / 40% (inputs, chips),
  never 3px charcoal. Hairlines are the luxury; the old 3px outline
  language is retired (legacy views that still declare
  `border-predictchain-charcoal` get a faint gold line via the guards in §2).
- **Spacing rhythm:** sections alternate `py-16` / `py-24`; cards use
  `p-4` or `p-5`; generous whitespace is intentional, not leftover.
- **Motion:** `--duration-fast: 120ms`, `--duration-base: 200ms`;
  transitions are `transform`, `box-shadow`, and `color`/`background`
  only. No parallax, no scroll-jacking. `prefers-reduced-motion: reduce`
  disables all of it. `--animate-fly` (fly-to-cart),
  `--animate-pop`, `--animate-marquee` and their keyframes are kept.

## 5. Components

- **Button:** pill (`rounded-full`), Jost 600, uppercase, `min-height:
  44px`, soft shadow, hover lifts `-1px`. Primary = amber fill + ink
  text (hover `amber-dark`); mustard = gold fill + ink text (hover
  `gold-dark`); ghost = transparent + 1px gold border + cream text
  (hover `border-gold` + `bg-cream/5`). On legacy light surfaces the
  ghost flips to ink text via the guards in §2.
- **Menu card (`.card-hard`):** surface background, 1px gold/25 border,
  soft shadow, `rounded-card`, cream text; image `aspect-[4/3]` with
  `object-cover` and a fixed height (no layout shift), price in Playfair
  on an amber pill rotated `-2deg`.
- **Badge / chip:** pill, uppercase, `0.75rem`, 600 weight, 1px gold/40
  border, surface background, cream text. Active / `aria-pressed` =
  amber fill + ink text. Veg = leaf border/text, spicy = chilli fill +
  cream text, deal = gold fill + ink text.
- **Sticker:** rotated (`-2deg`) pill label, gold fill + ink text,
  Playfair 600, soft shadow; used sparingly — one per section at most.
- **Price tag:** amber pill, Playfair 600, ink text, rotated `-2deg`,
  soft shadow.
- **Input (`.input-hard`):** surface background, 1px gold/40 border,
  cream text, muted placeholder, `min-height: 44px`, `rounded-lg`;
  focus = amber border + the global amber `:focus-visible` ring;
  `aria-invalid` = chilli border.
- **Label (`.label-hard`):** `0.75rem`, 600, `0.14em` tracking,
  uppercase, muted text (dark muted on light surfaces, ink on gold/red —
  see §2 guards).
- **Empty state:** gold/25 outline box on surface, Playfair heading, one
  sentence of real copy, one action. Never a blank page.
- **Loading:** skeleton blocks in cream/10 with a cream/10 border on
  dark (ink tints on legacy light pages) — never a bare spinner on a
  dark page.

## 6. Layout rhythm

- Mobile-first at 360px; touch targets ≥ 44px; sticky category nav on
  the menu page; cart button fixed bottom-right on mobile.
- Asymmetric hero: eyebrow kicker with a thin gold rule, serif headline
  left with one amber italic word, large round food crop right; a thin
  gold divider underneath, then the signature collection, then the story
  + stats, then the dark footer. Sections do not share identical
  padding/radius/shadow.
- Full-bleed dark bands (coal) break the ink page; a gold band is used
  sparingly (one per page at most) and always carries ink text.

## 7. Voice (copy rules)

Short, punchy, specific. Name the food, the cook, the time. Examples:
"Smashed, sauced, in your hands in 20 minutes." / "Charcoal-fired,
not deep-fried into submission." Never: "delicious food made with love",
"elevate your experience", lorem ipsum, fake five-star reviews, "John
Doe" / "Acme". Prices are always real numbers from the database; no
hard-coded menu copy in Blade.

## 8. Accessibility & performance

- WCAG AA contrast on dark (numbers in §2); visible amber focus rings;
  semantic HTML (`header`, `nav`, `main`, `footer`, `h1` once per page);
  `alt` text on every image (auto-generated alt from Image Studio,
  manual alt on upload).
- `prefers-reduced-motion` respected; `aria-live="polite"` on cart totals
  and order-status changes; Livewire loading states announced.
- `:root { color-scheme: dark }` so native controls (select lists, date
  pickers) render dark to match the dark inputs.
- LCP < 2.5s: hero image `fetchpriority="high"` with explicit
  `width`/`height`, everything below the fold `loading="lazy"`,
  responsive `srcset` from Media Library conversions, blur-up placeholder
  using the item's dominant colour.
- `lang` attribute set (`en`, `ur` with `dir="rtl"` when locale is `ur`).

## 9. Slice 1 contracts (verified against the real models, 2026-12-07)

Slice 2 reads only these fields — verified in `app/Models/*`, not assumed:

- **Money** is integer minor units (paisa) with a `_minor` suffix:
  `items.base_price_minor`, `item_variants.price_minor` (absolute, not a
  delta), `addons.price_minor`, `orders.subtotal_minor / tax_minor /
  service_charge_minor / discount_minor / delivery_fee_minor /
  total_minor`, `payments.amount_minor`.
- **Items:** `name`, `slug`, `description`, `base_price_minor`,
  `is_available`, `is_featured`, `is_spicy`, `is_vegetarian`,
  `prep_time_minutes`, `allergens` (array), `nutrition` (array, e.g.
  `{calories, protein_g, carbs_g, fat_g}`), `dominant_color`,
  `branch_id` (null = all branches). There is **no** `is_vegan` flag and
  **no** stock-quantity column — availability at checkout means
  `is_available` on the item and on its variant.
- **Images:** `ItemImage` (Media Library, single-file `image`
  collection) with `type` (`generated`|`uploaded`), `angle` (int),
  `status` (`pending`|`approved`|`rejected`), `prompt`, `seed`,
  `provider`, `cost_minor`. URL via
  `$image->getFirstMediaUrl('image')`; approved image via
  `$item->approvedImage()`. Fallback everywhere:
  `asset('images/placeholder.svg')`.
- **Promotions:** `code`, `type` (`percent`|`fixed`|`free_delivery`),
  `value_minor` (a percent number when `type` is `percent`),
  `max_discount_minor`, `minimum_order_minor`, `usage_limit`,
  `usage_count`, `per_customer_limit`, `isLive()`, `discountFor(int)`.
- **Delivery zones:** `branch_id`, `radius_km`, `polygon` (array of
  lat/lng points), `fee_minor`, `minimum_order_minor`. Zone validation
  is geographic: point-in-polygon when a polygon exists, otherwise
  haversine distance from the branch inside `radius_km`. Checkout
  collects optional `latitude`/`longitude` (browser geolocation); without
  coordinates the branch default fee/minimum applies and the order is
  flagged for the branch to confirm the zone.
- **Orders:** `order_number`, `channel` (`OrderChannel`), `fulfillment`
  (`FulfillmentType`), `status` (`OrderStatus`), `customer_name`,
  `customer_phone`, `delivery_address` (text), `token_number`,
  `promo_code`, `idempotency_key` (unique, nullable), `scheduled_for`,
  `special_note`, plus `customer_id` (nullable — guests order without an
  account; a `Customer` row is found-or-created by phone).
- **Branch:** `isOpenNow()`, `accepts_delivery` / `accepts_pickup`,
  `latitude` / `longitude`, per-branch `tax_percent` /
  `service_charge_percent` (null = `config('predictchain.tax_percent')` /
  `service_charge_percent`).
- **Config** (`config/predictchain.php`, owned by Slice 1): `tax_percent`
  (16.0), `service_charge_percent` (0.0), `delivery.default_fee_minor`
  (15000), `delivery.default_minimum_order_minor` (50000),
  `delivery.free_above_minor` (0 = disabled), `default_branch_id`,
  `max_discount_percent_without_pin` (10.0), `locales` (`en`, `ur`).
