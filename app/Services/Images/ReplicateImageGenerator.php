<?php

declare(strict_types=1);

namespace App\Services\Images;

use App\Contracts\ImageGenerator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Replicate driver (Flux / SDXL models). Replicate is async: create a
 * prediction, poll until it succeeds, then download the output URL.
 */
final class ReplicateImageGenerator implements ImageGenerator
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'black-forest-labs/flux-schnell',
        private readonly string $version = '',
    ) {}

    public function driverName(): string
    {
        return 'replicate';
    }

    public function estimatedCostMinor(ImageRequest $request): int
    {
        // Flux schnell ≈ $0.003/image; Flux pro ≈ $0.055. Conservative default.
        $rate = (float) config('image-generation.usd_to_pkr', 278.0);

        return (int) round(0.01 * $rate * 100);
    }

    public function generate(ImageRequest $request): ImageResult
    {
        return $this->generateVariants($request, 1)[0];
    }

    /** @return ImageResult[] */
    public function generateVariants(ImageRequest $request, int $count = 4): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('Replicate API token is not configured.');
        }

        $results = [];
        for ($i = 0; $i < $count; $i++) {
            $results[] = $this->runPrediction($request);
        }

        return $results;
    }

    private function runPrediction(ImageRequest $request): ImageResult
    {
        $create = Http::withToken($this->apiKey)
            ->timeout(60)
            ->post('https://api.replicate.com/v1/predictions', [
                'model' => $this->model,
                'version' => $this->version ?: null,
                'input' => [
                    'prompt' => $request->buildPrompt(),
                    'negative_prompt' => ImageRequest::negativePrompt(),
                    'aspect_ratio' => $request->aspectRatio,
                    'seed' => $request->seed,
                    'output_format' => 'png',
                ],
            ]);

        if (! $create->successful()) {
            Log::error('Replicate prediction failed', ['status' => $create->status(), 'body' => $create->body()]);
            throw new RuntimeException('Replicate prediction failed (HTTP '.$create->status().').');
        }

        $prediction = $create->json();
        $deadline = now()->addMinutes(5);
        while (in_array($prediction['status'] ?? '', ['starting', 'processing'], true) && now()->lt($deadline)) {
            sleep(3);
            $prediction = Http::withToken($this->apiKey)
                ->timeout(30)
                ->get('https://api.replicate.com/v1/predictions/'.$prediction['id'])
                ->json();
        }

        if (($prediction['status'] ?? '') !== 'succeeded' || empty($prediction['output'])) {
            Log::error('Replicate prediction did not succeed', ['prediction' => $prediction]);
            throw new RuntimeException('Replicate prediction did not succeed.');
        }

        $outputUrl = is_array($prediction['output']) ? $prediction['output'][0] : $prediction['output'];
        $binary = Http::timeout(120)->get($outputUrl)->body();
        [$width, $height] = array_map('intval', explode('x', $request->size));

        return new ImageResult(
            binary: $binary,
            url: $outputUrl,
            provider: 'replicate',
            model: $this->model,
            prompt: $request->buildPrompt(),
            negativePrompt: ImageRequest::negativePrompt(),
            seed: $request->seed,
            width: $width,
            height: $height,
            costMinor: $this->estimatedCostMinor($request),
        );
    }
}
