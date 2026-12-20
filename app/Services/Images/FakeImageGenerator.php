<?php

declare(strict_types=1);

namespace App\Services\Images;

use App\Contracts\ImageGenerator;

/**
 * Deterministic fake driver for tests and local dev. Produces a real,
 * valid 1024x1024 PNG (drawn with GD) whose colour is derived from the
 * seed + item name, so tests can assert on bytes, dimensions and cost
 * without any network or API key. Cost is always zero.
 */
final class FakeImageGenerator implements ImageGenerator
{
    public function driverName(): string
    {
        return 'fake';
    }

    public function estimatedCostMinor(ImageRequest $request): int
    {
        return 0;
    }

    public function generate(ImageRequest $request): ImageResult
    {
        return $this->generateVariants($request, 1)[0];
    }

    /** @return ImageResult[] */
    public function generateVariants(ImageRequest $request, int $count = 4): array
    {
        $results = [];
        for ($i = 0; $i < $count; $i++) {
            $seed = $request->seed ?? crc32($request->itemName.$i);
            $results[] = new ImageResult(
                binary: $this->renderPlaceholder($request->itemName, $seed, $i),
                url: null,
                provider: 'fake',
                model: 'fake-gd-1',
                prompt: $request->buildPrompt(),
                negativePrompt: ImageRequest::negativePrompt(),
                seed: $seed,
                width: 1024,
                height: 1024,
                costMinor: 0,
            );
        }

        return $results;
    }

    private function renderPlaceholder(string $label, int $seed, int $variant): string
    {
        $img = imagecreatetruecolor(1024, 1024);
        $r = ($seed >> 16) & 0xFF;
        $g = ($seed >> 8) & 0xFF;
        $b = $seed & 0xFF;
        $bg = imagecolorallocate($img, $r % 200 + 30, $g % 200 + 30, $b % 200 + 30);
        $fg = imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 0, 0, 1024, 1024, $bg);
        imagefilledellipse($img, 512, 512, 640, 640, $fg);
        imagestring($img, 5, 380, 500, 'FAKE v'.($variant + 1), imagecolorallocate($img, 30, 30, 30));
        imagestring($img, 3, 300, 540, substr($label, 0, 28), imagecolorallocate($img, 30, 30, 30));
        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
