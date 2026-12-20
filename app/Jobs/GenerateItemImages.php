<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Item;
use App\Services\Images\ImageStudioService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class GenerateItemImages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $itemId,
        public readonly array $options = [],
        public readonly int $angle = 0,
        public readonly ?int $requestedById = null,
    ) {}

    public function handle(ImageStudioService $studio): void
    {
        $item = Item::findOrFail($this->itemId);
        $request = $studio->buildRequest($item, $this->options, $this->requestedById);
        $studio->generateForItem($item, $request, $this->angle);
    }
}
