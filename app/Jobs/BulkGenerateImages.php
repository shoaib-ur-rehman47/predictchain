<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Item;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Bulk-generate images for every item missing an approved image.
 * One job per item, staggered by the rate limit, so a 50-item run does
 * not burst the provider. Cost was estimated and shown to the admin
 * before dispatch (see ImageStudio::startBulkGenerate).
 */
final class BulkGenerateImages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly array $itemIds,
        public readonly array $options = [],
        public readonly ?int $requestedById = null,
    ) {}

    public function handle(): void
    {
        $perMinute = (int) config('image-generation.bulk_rate_limit_per_minute', 6);
        $key = 'image-studio:bulk:'.($this->requestedById ?? 'guest');

        foreach ($this->itemIds as $itemId) {
            if (RateLimiter::tooManyAttempts($key, $perMinute)) {
                // Re-queue the remainder instead of dropping work.
                self::dispatch(
                    array_values(array_slice($this->itemIds, array_search($itemId, $this->itemIds, true))),
                    $this->options,
                    $this->requestedById,
                )->delay(now()->addMinute());

                return;
            }
            RateLimiter::hit($key, 60);

            $item = Item::find($itemId);
            if ($item === null || $item->images()->where('status', 'approved')->exists()) {
                continue;
            }

            GenerateItemImages::dispatch($item->id, $this->options, 0, $this->requestedById);
        }
    }
}
