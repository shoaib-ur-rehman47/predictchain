<?php

declare(strict_types=1);

/*
| spatie/laravel-medialibrary: the media table migration lives in
| database/migrations (published during verification) and the
| ItemImage model registers a single-file "image" collection. These
| tests prove the table exists and the collection round-trips a file.
*/

use App\Models\ItemImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

test('the media table exists after migrations', function (): void {
    expect(Schema::hasTable('media'))->toBeTrue()
        ->and(Schema::hasColumns('media', ['model_type', 'model_id', 'collection_name', 'file_name', 'disk', 'size']))->toBeTrue();
});

test('an item image stores and reads back a file through the media library', function (): void {
    Storage::fake('public');

    $item = makeItem();
    $image = ItemImage::create([
        'item_id' => $item->id,
        'type' => 'uploaded',
        'angle' => 0,
        'status' => 'approved',
        'provider' => 'manual',
    ]);

    $image->addMedia(UploadedFile::fake()->image('zinger.jpg', 800, 600))
        ->toMediaCollection('image');

    $media = $image->fresh()->getMedia('image');

    expect($media)->toHaveCount(1)
        ->and($media->first()->collection_name)->toBe('image')
        ->and($media->first()->file_name)->toBe('zinger.jpg')
        ->and($media->first()->model_type)->toBe(ItemImage::class)
        ->and($media->first()->model_id)->toBe($image->id);
    expect(Media::query()->count())->toBe(1);
});
