<?php

declare(strict_types=1);

namespace App\Services\Images;

use App\Contracts\ImageGenerator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Stability AI driver (SD3.5 / SDXL via the v2beta text-to-image API).
 */
final class StabilityImageGenerator implements ImageGenerator
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'sd3.5-large',
        private readonly string $size = '1024x1024',
    ) {}

    public function driverName(): string
    {
        return 'stability';
    }

    public function estimatedCostMinor(ImageRequest $request): int
    {
        // SD3.5 Large ≈ $0.065/image at list price.
        $rate = (float) config('image-generation.usd_to_pkr', 278.0);

        return (int) round(0.065 * $rate * 100);
    }

    public function generate(ImageRequest $request): ImageResult
    {
        return $this->generateVariants($request, 1)[0];
    }

    /** @return ImageResult[] */
    public function generateVariants(ImageRequest $request, int $count = 4): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('Stability AI API key is not configured.');
        }

        [$width, $height] = array_map('intval', explode('x', $request->size ?: $this->size));

        $results = [];
        for ($i = 0; $i < $count; $i++) {
            $response = Http::withToken($this->apiKey)
                ->timeout(180)
                ->asMultipart()
                ->post("https://api.stability.ai/v2beta/stable-image/generate/{$this->model}", [
                    ['name' => 'prompt', 'contents' => $request->buildPrompt()],
                    ['name' => 'negative_prompt', 'contents' => ImageRequest::negativePrompt()],
                    ['name' => 'aspect_ratio', 'contents' => $request->aspectRatio],
                    ['name' => 'output_format', 'contents' => 'png'],
                    ['name' => 'seed', 'contents' => (string) ($request->seed ?? random_int(0, 4294967295))],
                ]);

            if (! $response->successful()) {
                Log::error('Stability image generation failed', ['status' => $response->status(), 'body' => $response->body()]);
                throw new RuntimeException('Stability image generation failed (HTTP '.$response->status().').');
            }

            $results[] = new ImageResult(
                binary: $response->body(),
                url: null,
                provider: 'stability',
                model: $this->model,
                prompt: $request->buildPrompt(),
                negativePrompt: ImageRequest::negativePrompt(),
                seed: $request->seed,
                width: $width,
                height: $height,
                costMinor: $this->estimatedCostMinor($request),
                mimeType: 'image/png',
            );
        }

        return $results;
    }
}
