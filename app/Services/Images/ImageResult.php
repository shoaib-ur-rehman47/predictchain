<?php

declare(strict_types=1);

namespace App\Services\Images;

/**
 * One generated image. `binary` holds the raw bytes (PNG/JPEG/WebP as
 * returned by the provider); `url` is set when the provider hosts it.
 * Nothing here is persisted until a human approves it — see
 * ImageStudioService::approve().
 */
final readonly class ImageResult
{
    public function __construct(
        public ?string $binary,
        public ?string $url,
        public string $provider,
        public string $model,
        public string $prompt,
        public string $negativePrompt,
        public ?int $seed,
        public int $width,
        public int $height,
        public int $costMinor,
        public string $mimeType = 'image/png',
        public ?string $revisedPrompt = null,
    ) {}

    public function hasBinary(): bool
    {
        return $this->binary !== null && $this->binary !== '';
    }

    public function extension(): string
    {
        return match ($this->mimeType) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            default => 'png',
        };
    }
}
