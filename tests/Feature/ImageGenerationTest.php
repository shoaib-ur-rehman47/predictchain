<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Image generation feature tests (Image Studio, Slice 4)
|--------------------------------------------------------------------------
|
| Written against the REAL ImageStudioService
| (app/Services/Images/ImageStudioService.php) with the REAL fake driver
| (FakeImageGenerator — draws a real 1024x1024 PNG with GD, cost 0).
|
|   buildRequest()      — prompt from the template + brand style lock
|   generateForItem()   — N pending ItemImage rows (default 4), rate
|                         limited to 10/min per user
|   assertQualityGate() — throws below 800x800
|   approve()           — pending + ingredient confirmation required;
|                         supersedes the previous approved image
|   reject() / revertToPrevious() / history()
|   estimateCost()      — fake driver is always 0
|
| Two environment notes, both handled in-file:
|   1. No create_media_table migration was published for spatie
|      medialibrary, so this file creates a minimal `media` table in
|      beforeEach — test-only scaffolding, not a slice deliverable.
|   2. finalizeDerivatives() writes WebP + AVIF derivatives with
|      Intervention/GD, so generation tests skip when GD (or GD with
|      AVIF) is unavailable in the test runner.
*/

use App\Contracts\ImageGenerator;
use App\Livewire\Admin\ImageStudio;
use App\Models\Item;
use App\Models\ItemImage;
use App\Services\Images\FakeImageGenerator;
use App\Services\Images\ImageRequest;
use App\Services\Images\ImageResult;
use App\Services\Images\ImageStudioService;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    // Scaffolding for the missing medialibrary migration (see header).
    if (! Schema::hasTable('media')) {
        Schema::create('media', function ($table): void {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->uuid('uuid')->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });
    }
});

function imageStudioService(): ImageStudioService
{
    return app(ImageStudioService::class);
}

function studioItem(array $overrides = []): Item
{
    return makeItem(array_merge([
        'name' => 'Zinger Blast Burger',
        'description' => 'Crispy fried chicken, melted cheese, house sauce.',
    ], $overrides));
}

function requireGdWithAvif(): void
{
    if (! extension_loaded('gd') || ! function_exists('imageavif')) {
        test()->markTestSkipped('GD with AVIF support is required to write image derivatives.');
    }
}

test('the fake driver is wired as the default image generator', function (): void {
    expect(config('image-generation.driver'))->toBe('fake')
        ->and(app(ImageGenerator::class))->toBeInstanceOf(FakeImageGenerator::class)
        ->and(app(ImageGenerator::class)->driverName())->toBe('fake');
});

test('buildRequest builds the prompt from the template plus the brand style lock', function (): void {
    $item = studioItem();
    $request = imageStudioService()->buildRequest($item, ['seed' => 42], requestedById: 1);

    expect($request->itemName)->toBe('Zinger Blast Burger')
        ->and($request->keyIngredients)->toBe('Crispy fried chicken, melted cheese, house sauce.')
        ->and($request->seed)->toBe(42)
        ->and($request->variantCount)->toBe(4)
        ->and($request->itemId)->toBe($item->id)
        ->and($request->requestedById)->toBe(1);

    $prompt = $request->buildPrompt();
    expect($prompt)->toStartWith('Professional food photograph of Zinger Blast Burger, Crispy fried chicken, melted cheese, house sauce.')
        ->and($prompt)->toContain('no text, no logos, no watermark')
        ->and($prompt)->toContain('Brand style lock: '.ImageStudioService::styleLock())
        ->and(ImageRequest::negativePrompt())->toContain('blurry');
});

test('buildRequest falls back to the item name when no ingredients are given', function (): void {
    $item = studioItem(['description' => null]);
    $request = imageStudioService()->buildRequest($item, []);

    expect($request->keyIngredients)->toBe('Zinger Blast Burger');
});

test('the fake driver costs nothing, however many variants', function (): void {
    $item = studioItem();
    $request = imageStudioService()->buildRequest($item, ['seed' => 7]);

    expect(imageStudioService()->estimateCost($request))->toBe(0)
        ->and(imageStudioService()->estimateBulkCost([$item, studioItem(['name' => 'Masala Fries', 'slug' => 'fries-test-1'])]))->toBe(0);
});

test('generation produces four pending variants with real image bytes attached', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    $request = imageStudioService()->buildRequest($item, ['seed' => 123], $admin->id);

    $images = imageStudioService()->generateForItem($item, $request);

    expect($images)->toHaveCount(4);
    foreach ($images as $image) {
        expect($image)->toBeInstanceOf(ItemImage::class)
            ->and($image->status)->toBe('pending')
            ->and($image->type)->toBe('generated')
            ->and($image->provider)->toBe('fake')
            ->and($image->cost_minor)->toBe(0)
            ->and($image->getFirstMedia('image'))->not->toBeNull()
            ->and($image->fresh()->approved_at ?? null)->toBeNull();
    }

    expect($item->fresh()->approvedImage())->toBeNull(); // nothing approved yet
});

test('generation is rate limited to ten runs per minute per admin', function (): void {
    requireGdWithAvif();

    // Freeze time: ten real generations can take over a minute on a slow
    // runner, which would let the 60-second rate-limit window expire
    // before the eleventh run.
    $this->travelTo(now());

    $item = studioItem();
    $admin = makeUser('admin');
    $service = imageStudioService();

    for ($i = 0; $i < 10; $i++) {
        $service->generateForItem($item, $service->buildRequest($item, ['seed' => $i], $admin->id));
    }

    expect(fn () => $service->generateForItem($item, $service->buildRequest($item, ['seed' => 99], $admin->id)))
        ->toThrow(RuntimeException::class, 'rate limit');
});

test('the quality gate rejects images below 800 by 800', function (): void {
    $small = new ImageResult(
        binary: 'not-real-bytes', url: null, provider: 'fake', model: 'fake-gd-1',
        prompt: 'x', negativePrompt: 'y', seed: 1, width: 400, height: 400, costMinor: 0,
    );

    expect(fn () => imageStudioService()->assertQualityGate($small))
        ->toThrow(RuntimeException::class, 'below the minimum resolution (800x800)');

    $big = new ImageResult(
        binary: 'x', url: null, provider: 'fake', model: 'fake-gd-1',
        prompt: 'x', negativePrompt: 'y', seed: 1, width: 1024, height: 1024, costMinor: 0,
    );
    imageStudioService()->assertQualityGate($big);
    expect(true)->toBeTrue(); // no exception at 1024x1024
});

test('approving an image needs the ingredient-accuracy confirmation', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    [$image] = imageStudioService()->generateForItem(
        $item, imageStudioService()->buildRequest($item, ['seed' => 5], $admin->id)
    );

    expect(fn () => imageStudioService()->approve($image, $admin->id, false))
        ->toThrow(RuntimeException::class, 'Confirm the image matches the actual recipe');
    expect($image->fresh()->status)->toBe('pending');

    $approved = imageStudioService()->approve($image, $admin->id, true);

    expect($approved->status)->toBe('approved')
        ->and($item->fresh()->approvedImage()->id)->toBe($image->id)
        ->and(imageStudioService()->needsHumanReview($approved))->toBeFalse();
});

test('approving a second image supersedes the first for the same angle', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    $service = imageStudioService();

    [$first] = $service->generateForItem($item, $service->buildRequest($item, ['seed' => 1], $admin->id));
    [$second] = $service->generateForItem($item, $service->buildRequest($item, ['seed' => 2], $admin->id));

    $service->approve($first, $admin->id, true);
    $service->approve($second, $admin->id, true);

    expect($first->fresh()->status)->toBe('rejected') // kept for history / revert
        ->and($second->fresh()->status)->toBe('approved')
        ->and($item->fresh()->approvedImage()->id)->toBe($second->id);
});

test('an approved image cannot be approved again', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    $service = imageStudioService();
    [$image] = $service->generateForItem($item, $service->buildRequest($item, ['seed' => 3], $admin->id));

    $service->approve($image, $admin->id, true);

    expect(fn () => $service->approve($image, $admin->id, true))
        ->toThrow(RuntimeException::class, 'Only a pending image can be approved.');
});

test('rejecting an image marks it rejected and it stays out of the live slot', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    $service = imageStudioService();
    [$image] = $service->generateForItem($item, $service->buildRequest($item, ['seed' => 4], $admin->id));

    expect($service->reject($image)->status)->toBe('rejected')
        ->and($item->fresh()->approvedImage())->toBeNull();
});

test('revert restores the most recently superseded image', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    $service = imageStudioService();

    expect($service->revertToPrevious($item))->toBeNull(); // nothing to revert to

    [$first] = $service->generateForItem($item, $service->buildRequest($item, ['seed' => 1], $admin->id));
    [$second] = $service->generateForItem($item, $service->buildRequest($item, ['seed' => 2], $admin->id));
    $service->approve($first, $admin->id, true);
    $service->approve($second, $admin->id, true);

    $restored = $service->revertToPrevious($item);

    expect($restored->id)->toBe($first->id)
        ->and($restored->status)->toBe('approved')
        ->and($second->fresh()->status)->toBe('rejected')
        ->and($item->fresh()->approvedImage()->id)->toBe($first->id);
});

test('history lists generated images newest first with their prompts', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    $service = imageStudioService();
    $service->generateForItem($item, $service->buildRequest($item, ['seed' => 1], $admin->id));
    $service->generateForItem($item, $service->buildRequest($item, ['seed' => 2], $admin->id));

    $history = $service->history($item);

    expect($history)->toHaveCount(8)
        ->and($history->first()->prompt)->toContain('Zinger Blast Burger')
        ->and($history->every(fn (ItemImage $image) => $image->type === 'generated'))->toBeTrue();
});

test('a pending generated image always needs human review', function (): void {
    requireGdWithAvif();

    $item = studioItem();
    $admin = makeUser('admin');
    [$image] = imageStudioService()->generateForItem(
        $item, imageStudioService()->buildRequest($item, ['seed' => 8], $admin->id)
    );

    expect(imageStudioService()->needsHumanReview($image))->toBeTrue();
});

test('HTTP: the image studio opens for admins and is forbidden for sales staff', function (): void {
    $admin = makeUser('admin');
    $sales = makeUser('sales');

    $this->actingAs($admin)->get('/admin/image-studio')->assertOk();
    $this->actingAs($sales)->get('/admin/image-studio')->assertForbidden();
});

test('Livewire: the studio preview shows the prompt that will be sent', function (): void {
    $admin = makeUser('admin');
    $item = studioItem();

    Livewire::actingAs($admin)->test(ImageStudio::class)
        ->call('selectItem', $item->id)
        ->assertSet('selectedItemId', $item->id)
        ->assertSee('Zinger Blast Burger');
});
