<?php

declare(strict_types=1);

namespace App\Services\Images;

/**
 * Immutable input for one image generation.
 *
 * The prompt is always built by ImageStudioService from the dropdown
 * selections plus the brand style lock — callers never hand-assemble it.
 */
final readonly class ImageRequest
{
    public function __construct(
        public string $itemName,
        public string $keyIngredients,
        public string $presentation = 'on a charcoal ceramic plate',
        public string $cameraAngle = '45-degree angle, close crop',
        public string $lighting = 'warm directional daylight, soft shadows',
        public string $background = 'matte charcoal surface with a mustard napkin',
        public string $mood = 'bold street-food poster, appetizing, high contrast',
        public string $styleLock = '',
        public ?int $seed = null,
        public string $size = '1024x1024',
        public string $aspectRatio = '1:1',
        public int $variantCount = 4,
        public ?string $refineInstruction = null,
        public ?int $itemId = null,
        public ?int $requestedById = null,
    ) {}

    public function buildPrompt(): string
    {
        $prompt = sprintf(
            'Professional food photograph of %s, %s, served %s, %s, %s, %s, sharp focus, realistic textures, natural steam or melt where appropriate, no text, no logos, no watermark, no hands, accurate portion size',
            $this->itemName,
            $this->keyIngredients,
            $this->presentation,
            $this->cameraAngle,
            $this->lighting,
            $this->background,
        );

        if ($this->mood !== '') {
            $prompt .= ', '.$this->mood;
        }

        if ($this->styleLock !== '') {
            $prompt .= '. Brand style lock: '.$this->styleLock;
        }

        if ($this->refineInstruction !== null && $this->refineInstruction !== '') {
            $prompt .= '. Refinement: '.$this->refineInstruction;
        }

        return $prompt;
    }

    public static function negativePrompt(): string
    {
        return 'blurry, distorted food, extra toppings not in the recipe, plastic look, warped plates, text, watermark, people, cartoon';
    }

    public function withRefinement(string $instruction, ?int $seed = null): self
    {
        return new self(
            itemName: $this->itemName,
            keyIngredients: $this->keyIngredients,
            presentation: $this->presentation,
            cameraAngle: $this->cameraAngle,
            lighting: $this->lighting,
            background: $this->background,
            mood: $this->mood,
            styleLock: $this->styleLock,
            seed: $seed ?? $this->seed,
            size: $this->size,
            aspectRatio: $this->aspectRatio,
            variantCount: $this->variantCount,
            refineInstruction: $instruction,
            itemId: $this->itemId,
            requestedById: $this->requestedById,
        );
    }
}
