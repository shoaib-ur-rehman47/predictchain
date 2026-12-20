<?php

declare(strict_types=1);

namespace App\Services\Images;

use App\Contracts\ImageGenerator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * OpenAI Images driver (gpt-image-1 / dall-e-3).
 * API key comes from encrypted config — never from the repo or .env.example.
 */
final class OpenAiImageGenerator implements ImageGenerator
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gpt-image-1',
        private readonly string $size = '1024x1024',
    ) {}

    public function driverName(): string
    {
        return 'openai';
    }

    public function estimatedCostMinor(ImageRequest $request): int
    {
        // gpt-image-1 1024x1024 ≈ $0.011/image; dall-e-3 ≈ $0.040. Priced in
        // PKR paisa at the configured FX rate so the cost estimate is honest.
        $usd = $this->model === 'dall-e-3' ? 0.040 : 0.011;
        $rate = (float) config('image-generation.usd_to_pkr', 278.0);

        return (int) round($usd * $rate * 100);
    }

    public function generate(ImageRequest $request): ImageResult
    {
        return $this->generateVariants($request, 1)[0];
    }

    /** @return ImageResult[] */
    public function generateVariants(ImageRequest $request, int $count = 4): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('OpenAI API key is not configured.');
        }

        $results = [];
        for ($i = 0; $i < $count; $i++) {
            $payload = [
                'model' => $this->model,
                'prompt' => $request->buildPrompt(),
                'size' => $request->size ?: $this->size,
                'n' => 1,
            ];
            if ($this->model === 'dall-e-3') {
                $payload['quality'] = 'hd';
                $payload['style'] = 'natural';
            }

            $response = Http::withToken($this->apiKey)
                ->timeout(180)
                ->post('https://api.openai.com/v1/images/generations', $payload);

            if (! $response->successful()) {
                Log::error('OpenAI image generation failed', ['status' => $response->status(), 'body' => $response->body()]);
                throw new RuntimeException('OpenAI image generation failed (HTTP '.$response->status().').');
            }

            $data = $response->json('data.0');
            $b64 = $data['b64_json'] ?? null;
            $results[] = new ImageResult(
                binary: $b64 !== null ? (string) base64_decode($b64, true) : null,
                url: $data['url'] ?? null,
                provider: 'openai',
                model: $this->model,
                prompt: $request->buildPrompt(),
                negativePrompt: ImageRequest::negativePrompt(),
                seed: $request->seed,
                width: 1024,
                height: 1024,
                costMinor: $this->estimatedCostMinor($request),
                revisedPrompt: $data['revised_prompt'] ?? null,
            );
        }

        return $results;
    }
}
