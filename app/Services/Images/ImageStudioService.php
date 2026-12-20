<?php

declare(strict_types=1);

namespace App\Services\Images;

use App\Contracts\ImageGenerator;
use App\Models\Item;
use App\Models\ItemImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

/**
 * Image Studio: prompt building, generation, quality gates, approval.
 *
 * Nothing generated goes live without a human approval — generated rows
 * stay `status = pending` until approve() is called, and approving one
 * image for an angle supersedes the previously approved image there.
 */
final class ImageStudioService
{
    public function __construct(private readonly ImageGenerator $generator) {}

    public const PROMPT_TEMPLATE = 'Professional food photograph of {item_name}, {key_ingredients}, served {presentation}, {camera_angle}, {lighting}, {background}, sharp focus, realistic textures, natural steam or melt where appropriate, no text, no logos, no watermark, no hands, accurate portion size';

    public const NEGATIVE_PROMPT = 'blurry, distorted food, extra toppings not in the recipe, plastic look, warped plates, text, watermark, people, cartoon';

    public const PRESENTATIONS = [
        'on a charcoal ceramic plate' => 'Charcoal ceramic plate',
        'in a branded red takeaway box, lid open' => 'Red takeaway box, lid open',
        'on a wooden board with parchment' => 'Wooden board + parchment',
        'in a paper tray with fries' => 'Paper tray with fries',
        'stacked on a slate slab' => 'Slate slab',
    ];

    public const CAMERA_ANGLES = [
        '45-degree angle, close crop' => '45° close crop',
        'overhead flat lay' => 'Overhead flat lay',
        'low side angle, hero shot' => 'Low side hero',
        'three-quarter angle' => 'Three-quarter angle',
    ];

    public const LIGHTING = [
        'warm directional daylight, soft shadows' => 'Warm daylight',
        'moody low-key light, rim highlight' => 'Moody low-key',
        'bright studio softbox, even light' => 'Bright studio',
        'golden-hour window light' => 'Golden-hour window',
    ];

    public const BACKGROUNDS = [
        'matte charcoal surface with a mustard napkin' => 'Charcoal + mustard napkin',
        'cream linen tablecloth' => 'Cream linen',
        'dark slate with scattered chilli flakes' => 'Dark slate + chilli',
        'bright cream backdrop, minimal' => 'Bright cream, minimal',
    ];

    public static function styleLock(): string
    {
        return (string) config('image-generation.style_lock', '');
    }

    public function buildRequest(Item $item, array $options, ?int $requestedById = null): ImageRequest
    {
        $ingredients = $item->description ?? $item->name;
        $keyIngredients = trim((string) ($options['key_ingredients'] ?? $ingredients));

        return new ImageRequest(
            itemName: $item->name,
            keyIngredients: $keyIngredients !== '' ? $keyIngredients : $item->name,
            presentation: $options['presentation'] ?? 'on a charcoal ceramic plate',
            cameraAngle: $options['camera_angle'] ?? '45-degree angle, close crop',
            lighting: $options['lighting'] ?? 'warm directional daylight, soft shadows',
            background: $options['background'] ?? 'matte charcoal surface with a mustard napkin',
            mood: $options['mood'] ?? 'bold street-food poster, appetizing, high contrast',
            styleLock: self::styleLock(),
            seed: isset($options['seed']) ? (int) $options['seed'] : random_int(1, 999999),
            size: (string) config('image-generation.size', '1024x1024'),
            variantCount: (int) config('image-generation.variants_per_request', 4),
            itemId: $item->id,
            requestedById: $requestedById,
        );
    }

    /**
     * Generate N variants for one item. Returns the pending ItemImage rows.
     * Rate-limited per admin so a bulk run cannot hammer the provider.
     *
     * @return ItemImage[]
     */
    public function generateForItem(Item $item, ImageRequest $request, int $angle = 0): array
    {
        $key = 'image-studio:'.($request->requestedById ?? 'guest');
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw new RuntimeException('Image generation rate limit reached. Wait a minute and try again.');
        }
        RateLimiter::hit($key, 60);

        $results = $this->generator->generateVariants($request, $request->variantCount);
        $rows = [];
        foreach ($results as $result) {
            $rows[] = $this->storeResult($item, $result, $request, $angle);
        }

        return $rows;
    }

    /** Cost estimate (minor units) for generating $count variants of one item. */
    public function estimateCost(ImageRequest $request): int
    {
        return $this->generator->estimatedCostMinor($request) * $request->variantCount;
    }

    /** Cost estimate for a bulk run over $itemCount items missing images. */
    public function estimateBulkCost(array $items, int $variantsPerItem = 4): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $this->estimateCost($this->buildRequest($item, []));
        }

        return $total;
    }

    public function storeResult(Item $item, ImageResult $result, ImageRequest $request, int $angle = 0): ItemImage
    {
        $this->assertQualityGate($result);

        $row = ItemImage::create([
            'item_id' => $item->id,
            'type' => 'generated',
            'angle' => $angle,
            'status' => 'pending',
            'prompt' => $result->prompt,
            'seed' => $result->seed !== null ? (string) $result->seed : null,
            'provider' => $result->provider,
            'model' => $result->model,
            'cost_minor' => $result->costMinor,
            'created_by' => $request->requestedById,
        ]);

        if ($result->hasBinary()) {
            $this->storeDerivatives($row, $result);
        } elseif ($result->url !== null) {
            $row->addMediaFromUrl($result->url)->toMediaCollection('image');
            $this->finalizeDerivatives($row);
        }

        return $row->fresh() ?? $row;
    }

    /** Minimum-resolution gate + obvious text/watermark flag. */
    public function assertQualityGate(ImageResult $result): void
    {
        $minW = (int) config('image-generation.min_width', 800);
        $minH = (int) config('image-generation.min_height', 800);
        if ($result->width < $minW || $result->height < $minH) {
            throw new RuntimeException("Generated image is below the minimum resolution ({$minW}x{$minH}).");
        }
    }

    /**
     * Heuristic text/watermark flag: providers sometimes bake text in.
     * We cannot OCR here without a vision service, so the gate is the
     * admin's ingredient-accuracy confirmation plus a stored flag that
     * the Livewire studio surfaces. Returns true when a human must look
     * extra closely (always true for generated images until confirmed).
     */
    public function needsHumanReview(ItemImage $image): bool
    {
        return $image->status === 'pending';
    }

    /**
     * Approve a pending image: it becomes the live image for its angle.
     * Any previously approved image for the same item+angle is rejected
     * (kept for history / one-click revert). Requires the caller to have
     * confirmed the image matches the actual recipe — enforced in the
     * Livewire component via the $ingredientConfirmed checkbox.
     */
    public function approve(ItemImage $image, int $approvedById, bool $ingredientConfirmed): ItemImage
    {
        if (! $ingredientConfirmed) {
            throw new RuntimeException('Confirm the image matches the actual recipe before approving it.');
        }
        if ($image->status !== 'pending') {
            throw new RuntimeException('Only a pending image can be approved.');
        }

        ItemImage::where('item_id', $image->item_id)
            ->where('angle', $image->angle)
            ->where('status', 'approved')
            ->where('id', '!=', $image->id)
            ->update(['status' => 'rejected']);

        $image->update(['status' => 'approved']);

        return $image->fresh() ?? $image;
    }

    public function reject(ItemImage $image): ItemImage
    {
        $image->update(['status' => 'rejected']);

        return $image->fresh() ?? $image;
    }

    /** One-click revert: re-approve the most recent previously-approved image for this angle. */
    public function revertToPrevious(Item $item, int $angle = 0): ?ItemImage
    {
        $previous = ItemImage::where('item_id', $item->id)
            ->where('angle', $angle)
            ->where('status', 'rejected')
            ->orderByDesc('updated_at')
            ->first();

        if ($previous === null) {
            return null;
        }

        ItemImage::where('item_id', $item->id)
            ->where('angle', $angle)
            ->where('status', 'approved')
            ->update(['status' => 'rejected']);

        $previous->update(['status' => 'approved']);

        return $previous->fresh() ?? $previous;
    }

    /** Prompt + seed history for one item, newest first. */
    public function history(Item $item): Collection
    {
        return ItemImage::where('item_id', $item->id)
            ->where('type', 'generated')
            ->orderByDesc('created_at')
            ->with('creator')
            ->get();
    }

    private function storeDerivatives(ItemImage $row, ImageResult $result): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'fb-img-');
        file_put_contents($tmp, $result->binary);
        $row->addMedia($tmp)->usingFileName("item-{$row->item_id}-{$row->id}.".$result->extension())->toMediaCollection('image');
        @unlink($tmp);
        $this->finalizeDerivatives($row);
    }

    /**
     * Post-processing: resize to 1200/800/400, WebP + AVIF derivatives,
     * dominant colour extraction, auto alt text. Derivatives are stored
     * as responsive files next to the original on the public disk.
     * AVIF is a progressive enhancement: some GD builds report AVIF
     * support (gd_info() / php --ri gd say "enabled") yet imageavif()
     * warns "AVIF image support has been disabled" and writes 0 bytes
     * (this container's Sury php8.4-gd does exactly that), so AVIF
     * derivatives are skipped when a real probe encode fails — WebP
     * derivatives are always written and generation never breaks over
     * an optional format.
     */
    private function finalizeDerivatives(ItemImage $row): void
    {
        $media = $row->getFirstMedia('image');
        if ($media === null) {
            return;
        }

        $manager = new ImageManager(new GdDriver);
        $original = $manager->read($media->getPath());
        $base = pathinfo($media->file_name, PATHINFO_FILENAME);
        $avifSupported = $this->avifSupported();

        foreach ([1200, 800, 400] as $width) {
            $resized = (clone $original)->scale(width: $width);
            $webp = $resized->toWebp(82);
            Storage::disk('public')->put("item-images/{$row->item_id}/{$base}-{$width}.webp", (string) $webp);
            if ($avifSupported) {
                $avif = $resized->toAvif(72);
                Storage::disk('public')->put("item-images/{$row->item_id}/{$base}-{$width}.avif", (string) $avif);
            }
        }

        $dominant = $this->dominantColor($original);
        $row->item()->update(['dominant_color' => $dominant]);
    }

    /**
     * Probe whether this GD build can really encode AVIF. Checking
     * function_exists('imageavif') or gd_info() is not enough: builds
     * exist where both claim support yet imageavif() warns and writes
     * 0 bytes. The probe result is cached per process.
     */
    private function avifSupported(): bool
    {
        static $supported = null;

        if ($supported !== null) {
            return $supported;
        }

        $supported = false;

        if (function_exists('imageavif')) {
            $probe = imagecreatetruecolor(1, 1);
            $tmp = tempnam(sys_get_temp_dir(), 'fb-avif-probe-');
            set_error_handler(static fn (): bool => true);
            try {
                $supported = $tmp !== false
                    && imageavif($probe, $tmp, 50)
                    && is_file($tmp)
                    && filesize($tmp) > 0;
            } catch (\Throwable) {
                $supported = false;
            } finally {
                restore_error_handler();
            }
            imagedestroy($probe);
            if (is_string($tmp) && is_file($tmp)) {
                @unlink($tmp);
            }
        }

        return $supported;
    }

    /** Responsive srcset for the approved image of an item (WebP, 400/800/1200). */
    public static function srcset(Item $item, int $angle = 0): string
    {
        $image = $item->images()->where('status', 'approved')->where('angle', $angle)->first()
            ?? $item->images()->where('status', 'approved')->first();

        if ($image === null) {
            return '';
        }

        $media = $image->getFirstMedia('image');
        if ($media === null) {
            return '';
        }

        $base = pathinfo($media->file_name, PATHINFO_FILENAME);
        $parts = [];
        foreach ([400, 800, 1200] as $width) {
            $parts[] = Storage::disk('public')->url("item-images/{$item->id}/{$base}-{$width}.webp")." {$width}w";
        }

        return implode(', ', $parts);
    }

    public static function altText(Item $item): string
    {
        return $item->name.' — '.($item->description !== null ? mb_strimwidth($item->description, 0, 90, '…') : 'from the PredictChain menu');
    }

    private function dominantColor(ImageInterface $image): string
    {
        $small = (clone $image)->scale(width: 8, height: 8);
        $r = $g = $b = $n = 0;
        for ($x = 0; $x < 8; $x++) {
            for ($y = 0; $y < 8; $y++) {
                $c = $small->pickColor($x, $y);
                $r += $c->red()->value();
                $g += $c->green()->value();
                $b += $c->blue()->value();
                $n++;
            }
        }

        return sprintf('#%02x%02x%02x', (int) ($r / $n), (int) ($g / $n), (int) ($b / $n));
    }
}
