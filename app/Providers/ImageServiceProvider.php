<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ImageGenerator;
use App\Services\Images\FakeImageGenerator;
use App\Services\Images\OpenAiImageGenerator;
use App\Services\Images\ReplicateImageGenerator;
use App\Services\Images\StabilityImageGenerator;
use Illuminate\Support\ServiceProvider;

final class ImageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ImageGenerator::class, function (): ImageGenerator {
            // Keys may also live encrypted in admin settings; env is the fallback.
            $driver = (string) config('image-generation.driver', 'fake');
            $model = config('image-generation.model');
            $size = (string) config('image-generation.size', '1024x1024');

            return match ($driver) {
                'openai' => new OpenAiImageGenerator(
                    apiKey: (string) (config('image-generation.drivers.openai.key') ?? ''),
                    model: $model ?: 'gpt-image-1',
                    size: $size,
                ),
                'stability' => new StabilityImageGenerator(
                    apiKey: (string) (config('image-generation.drivers.stability.key') ?? ''),
                    model: $model ?: 'sd3.5-large',
                    size: $size,
                ),
                'replicate' => new ReplicateImageGenerator(
                    apiKey: (string) (config('image-generation.drivers.replicate.token') ?? ''),
                    model: $model ?: 'black-forest-labs/flux-schnell',
                ),
                default => new FakeImageGenerator,
            };
        });
    }
}
