<?php

declare(strict_types=1);

return [
    'driver' => env('IMAGE_GENERATOR_DRIVER', 'fake'), // openai | stability | replicate | fake
    'model' => env('IMAGE_GENERATOR_MODEL'),
    'size' => env('IMAGE_GENERATOR_SIZE', '1024x1024'),
    'variants_per_request' => (int) env('IMAGE_GENERATOR_VARIANTS', 4),
    'min_width' => 800,
    'min_height' => 800,

    'drivers' => [
        'openai' => ['key' => env('OPENAI_API_KEY')],
        'stability' => ['key' => env('STABILITY_API_KEY')],
        'replicate' => ['token' => env('REPLICATE_API_TOKEN')],
        'fake' => [],
    ],

    // Brand style lock appended to every prompt (see Image Studio, Slice 4).
    'style_lock' => env(
        'IMAGE_STYLE_LOCK',
        'warm natural light, charcoal slate background, cream ceramic plate, overhead 45 degree angle, sharp focus, realistic textures'
    ),

    'prompt_template' => 'Professional food photograph of {item_name}, {key_ingredients}, served {presentation}, {camera_angle}, {lighting}, {background}, sharp focus, realistic textures, natural steam or melt where appropriate, no text, no logos, no watermark, no hands, accurate portion size',
    'negative_prompt' => 'blurry, distorted food, extra toppings not in the recipe, plastic look, warped plates, text, watermark, people, cartoon',
];
