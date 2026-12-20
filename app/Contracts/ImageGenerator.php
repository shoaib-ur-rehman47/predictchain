<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;

interface ImageGenerator
{
    public function generate(ImageRequest $request): ImageResult;

    /** @return ImageResult[] */
    public function generateVariants(ImageRequest $request, int $count = 4): array;

    public function driverName(): string;

    /** Estimated cost in minor units (PKR paisa) for one generation. */
    public function estimatedCostMinor(ImageRequest $request): int;
}
