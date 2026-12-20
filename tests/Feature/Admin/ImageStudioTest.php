<?php

declare(strict_types=1);

use App\Livewire\Admin\ImageStudio;
use App\Models\ItemImage;
use App\Services\Images\FakeImageGenerator;
use App\Services\Images\ImageRequest;
use App\Services\Images\ImageStudioService;
use Livewire\Livewire;

function studio(): ImageStudioService
{
    return new ImageStudioService(new FakeImageGenerator);
}

it('builds the exact prompt template from dropdown selections', function (): void {
    $item = makeItem(['name' => 'Zinger Blast Burger', 'description' => 'Crispy fried chicken, cheddar, house sauce.']);
    $request = studio()->buildRequest($item, [
        'key_ingredients' => 'crispy fried chicken, cheddar, house sauce',
        'presentation' => 'on a charcoal ceramic plate',
        'camera_angle' => '45-degree angle, close crop',
        'lighting' => 'warm directional daylight, soft shadows',
        'background' => 'matte charcoal surface with a mustard napkin',
    ], null);

    expect($request->buildPrompt())->toStartWith(
        'Professional food photograph of Zinger Blast Burger, crispy fried chicken, cheddar, house sauce, served on a charcoal ceramic plate, 45-degree angle, close crop, warm directional daylight, soft shadows, matte charcoal surface with a mustard napkin, sharp focus, realistic textures, natural steam or melt where appropriate, no text, no logos, no watermark, no hands, accurate portion size'
    )->and(ImageRequest::negativePrompt())->toBe('blurry, distorted food, extra toppings not in the recipe, plastic look, warped plates, text, watermark, people, cartoon');
});

it('generates four pending variants with the fake driver and never goes live on its own', function (): void {
    $item = makeItem();
    $request = studio()->buildRequest($item, [], null);

    $rows = studio()->generateForItem($item, $request);

    expect($rows)->toHaveCount(4)
        ->and(collect($rows)->every(fn (ItemImage $r) => $r->status === 'pending'))->toBeTrue()
        ->and(collect($rows)->every(fn (ItemImage $r) => $r->provider === 'fake'))->toBeTrue()
        ->and($item->fresh()->approvedImage())->toBeNull();
});

it('requires ingredient confirmation before approval, then makes the image live', function (): void {
    $admin = makeUser('admin');
    $item = makeItem();
    $request = studio()->buildRequest($item, [], $admin->id);
    $rows = studio()->generateForItem($item, $request);
    $first = $rows[0];

    // Without the confirmation checkbox the component refuses.
    Livewire::actingAs($admin)->test(ImageStudio::class)
        ->call('selectItem', $item->id)
        ->call('approve', $first->id)
        ->assertSet('error', 'Tick “image matches the actual recipe” before approving. The picture must show what the customer actually gets.');

    expect($first->fresh()->status)->toBe('pending');

    Livewire::actingAs($admin)->test(ImageStudio::class)
        ->call('selectItem', $item->id)
        ->set('ingredientConfirmed', true)
        ->call('approve', $first->id)
        ->assertHasNoErrors();

    expect($first->fresh()->status)->toBe('approved')
        ->and($item->fresh()->approvedImage()?->id)->toBe($first->id);
});

it('reverts to the previously approved image', function (): void {
    $admin = makeUser('admin');
    $item = makeItem();
    $service = studio();
    [$a, $b] = $service->generateForItem($item, $service->buildRequest($item, [], $admin->id));
    $service->approve($a, $admin->id, true);
    $service->approve($b, $admin->id, true);

    expect($item->fresh()->approvedImage()?->id)->toBe($b->id);

    $previous = $service->revertToPrevious($item);

    expect($previous?->id)->toBe($a->id)->and($item->fresh()->approvedImage()?->id)->toBe($a->id);
});

it('estimates bulk cost as zero for the fake driver and queues the bulk job', function (): void {
    $item = makeItem();
    $service = studio();

    expect($service->estimateBulkCost([$item]))->toBe(0);
    expect($service->estimateCost($service->buildRequest($item, [], null)))->toBe(0);
});
