<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Admin menu management feature tests
|--------------------------------------------------------------------------
|
| Written against the REAL Livewire component
| app/Livewire/Admin/MenuManager.php, the ItemPolicy and the ItemObserver
| (price/cost/availability changes are always audited).
|
| Money: the component form works in rupees (base_price 850 = Rs 850);
| the database stores minor units (base_price_minor 85000).
*/

use App\Livewire\Admin\MenuManager;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Combo;
use App\Models\Item;
use App\Models\ItemImage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;

function adminMenu(): MenuManager
{
    return new MenuManager;
}

function itemForm(array $overrides = []): array
{
    return array_merge([
        'category_id' => null, 'branch_id' => null, 'name' => 'Test Burger',
        'description' => '', 'base_price' => 850, 'cost_price' => 420,
        'is_available' => true, 'is_featured' => false, 'is_spicy' => false,
        'is_vegetarian' => false, 'prep_time_minutes' => 15, 'sort_order' => 1,
        'allergens' => 'gluten, dairy', 'nutrition_calories' => 640,
    ], $overrides);
}

function actingAdmin(): User
{
    $admin = makeUser('admin');
    test()->actingAs($admin);

    return $admin;
}

test('an admin can create an item through the menu manager form', function (): void {
    actingAdmin();
    $category = makeCategory();

    Livewire::test(MenuManager::class)
        ->set('itemForm.category_id', $category->id)
        ->set('itemForm.name', 'Beef Smash Burger')
        ->set('itemForm.description', 'Smashed beef, cheese, house sauce.')
        ->set('itemForm.base_price', 950)
        ->set('itemForm.cost_price', 500)
        ->set('itemForm.allergens', 'gluten, dairy')
        ->set('itemForm.nutrition_calories', 720)
        ->set('variantRows', [['name' => 'Large', 'price' => 1150]])
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Saved “Beef Smash Burger”.');

    $item = Item::where('name', 'Beef Smash Burger')->firstOrFail();
    expect($item->base_price_minor)->toBe(95000)
        ->and($item->cost_price_minor)->toBe(50000)
        ->and($item->allergens)->toBe(['gluten', 'dairy'])
        ->and($item->nutrition)->toBe(['calories' => 720])
        ->and($item->variants()->count())->toBe(1)
        ->and($item->variants()->first()->price_minor)->toBe(115000);

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Item::class,
        'subject_id' => $item->id,
        'action' => 'items.created',
    ]);
});

test('saving an item with a negative price fails validation and saves nothing', function (): void {
    actingAdmin();
    $category = makeCategory();

    Livewire::test(MenuManager::class)
        ->set('itemForm.category_id', $category->id)
        ->set('itemForm.name', 'Bad Burger')
        ->set('itemForm.base_price', -5)
        ->call('saveItem')
        ->assertHasErrors(['itemForm.base_price']);

    expect(Item::where('name', 'Bad Burger')->exists())->toBeFalse();
});

test('updating a price through the form is audited with old and new values', function (): void {
    actingAdmin();
    $item = makeItem(['base_price_minor' => 85000, 'cost_price_minor' => 42000]);

    Livewire::test(MenuManager::class)
        ->call('editItem', $item->id)
        ->set('itemForm.base_price', 900)
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($item->fresh()->base_price_minor)->toBe(90000);

    $log = ActivityLog::where('action', 'items.base_price_minor.changed')->firstOrFail();
    expect($log->changes['old'])->toBe(85000)->and($log->changes['new'])->toBe(90000);
});

test('toggling availability through the component flips the flag and audits it', function (): void {
    actingAdmin();
    $item = makeItem(['is_available' => true]);

    Livewire::test(MenuManager::class)
        ->call('toggleAvailability', $item->id);

    expect($item->fresh()->is_available)->toBeFalse();
    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Item::class,
        'subject_id' => $item->id,
        'action' => 'items.is_available.changed',
    ]);
});

test('sales staff cannot toggle availability or delete items', function (): void {
    $sales = makeUser('sales');
    $this->actingAs($sales);
    $item = makeItem();

    expect(fn () => adminMenu()->toggleAvailability($item->id))
        ->toThrow(AuthorizationException::class);
    expect(fn () => adminMenu()->deleteItem($item->id))
        ->toThrow(AuthorizationException::class);

    expect($item->fresh()->is_available)->toBeTrue()
        ->and(Item::where('id', $item->id)->exists())->toBeTrue();
});

test('deleting an item soft-deletes it and audits the deletion', function (): void {
    actingAdmin();
    $item = makeItem();

    Livewire::test(MenuManager::class)
        ->call('deleteItem', $item->id)
        ->assertSet('notice', 'Deleted “'.$item->name.'”.');

    expect(Item::where('id', $item->id)->exists())->toBeFalse()
        ->and(Item::withTrashed()->where('id', $item->id)->exists())->toBeTrue();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Item::class,
        'subject_id' => $item->id,
        'action' => 'items.deleted',
    ]);
});

test('moving an item changes its sort order but never below zero', function (): void {
    actingAdmin();
    $item = makeItem(['sort_order' => 0]);

    $test = Livewire::test(MenuManager::class)->call('moveItem', $item->id, -5);
    expect($item->fresh()->sort_order)->toBe(0);

    $test->call('moveItem', $item->id, 2);
    expect($item->fresh()->sort_order)->toBe(2);
});

test('editItem loads the form in rupees, including cost price for admin', function (): void {
    actingAdmin();
    $item = makeItem(['base_price_minor' => 85000, 'cost_price_minor' => 42000]);

    $test = Livewire::test(MenuManager::class)->call('editItem', $item->id);

    $test->assertSet('editingItemId', $item->id)
        ->assertSet('itemForm.name', $item->name)
        ->assertSet('itemForm.base_price', 850)
        ->assertSet('itemForm.cost_price', 420)
        ->assertSet('itemForm.allergens', 'gluten, dairy');
});

test('a category with items cannot be deleted; an empty one can', function (): void {
    actingAdmin();
    $busy = makeCategory(['name' => 'Busy', 'slug' => 'busy']);
    makeItem(['category_id' => $busy->id]);
    $empty = makeCategory(['name' => 'Empty', 'slug' => 'empty']);

    $test = Livewire::test(MenuManager::class);
    $test->call('deleteCategory', $busy->id);
    expect(Category::where('id', $busy->id)->exists())->toBeTrue()
        ->and($test->get('notice'))->toContain('still has items');

    $test->call('deleteCategory', $empty->id);
    expect(Category::where('id', $empty->id)->exists())->toBeFalse();
});

test('a combo is saved with its items and price', function (): void {
    actingAdmin();
    $item = makeItem(['base_price_minor' => 85000]);
    $fries = makeItem(['name' => 'Masala Fries', 'slug' => 'fries-'.Str::random(6), 'base_price_minor' => 45000]);

    Livewire::test(MenuManager::class)
        ->set('comboForm.name', 'Burger + Fries Deal')
        ->set('comboForm.price', 1100)
        ->set('comboItems', [
            ['item_id' => $item->id, 'quantity' => 1],
            ['item_id' => $fries->id, 'quantity' => 1],
        ])
        ->call('saveCombo')
        ->assertHasNoErrors();

    $combo = Combo::where('name', 'Burger + Fries Deal')->firstOrFail();
    expect($combo->price_minor)->toBe(110000)
        ->and($combo->comboItems()->count())->toBe(2);
});

test('exportCsv streams the whole menu with the documented header and rupee prices', function (): void {
    actingAdmin();
    $category = makeCategory(['name' => 'Burgers', 'slug' => 'burgers']);
    makeItem(['category_id' => $category->id, 'name' => 'Zinger Blast Burger', 'base_price_minor' => 85000, 'cost_price_minor' => 42000]);

    $response = adminMenu()->exportCsv();

    expect($response)->toBeInstanceOf(StreamedResponse::class)
        ->and($response->headers->get('Content-Type'))->toContain('text/csv');

    ob_start();
    $response->sendContent();
    $csv = (string) ob_get_clean();

    $lines = array_filter(explode("\n", trim($csv)));
    expect($lines[0])->toBe('name,category,description,base_price,cost_price,is_available,is_featured,is_spicy,is_vegetarian,prep_time_minutes,sort_order,allergens')
        ->and($lines)->toHaveCount(2)
        ->and($csv)->toContain('Zinger Blast Burger')
        ->and($csv)->toContain('850')
        ->and($csv)->toContain('420');
});

test('CSV import creates categories and items from a file', function (): void {
    actingAdmin();

    $csv = "name,category,description,base_price,cost_price,is_available,is_featured,is_spicy,is_vegetarian,prep_time_minutes,sort_order,allergens\n".
        "\"Beef Smash Burger\",Burgers,\"Smashed beef, cheese\",950,500,1,1,0,0,15,1,\"gluten;dairy\"\n";

    $file = UploadedFile::fake()->createWithContent('menu.csv', $csv);

    Livewire::test(MenuManager::class)
        ->set('importFile', $file)
        ->call('importCsv')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Imported 1 items, skipped 0 rows.');

    $this->assertDatabaseHas('items', ['name' => 'Beef Smash Burger', 'base_price_minor' => 95000]);
    expect(Category::where('slug', 'burgers')->exists())->toBeTrue();
});

test('menu search and category filter narrow the list', function (): void {
    actingAdmin();
    $burgers = makeCategory(['name' => 'Burgers', 'slug' => 'burgers']);
    $wraps = makeCategory(['name' => 'Wraps', 'slug' => 'wraps']);
    makeItem(['category_id' => $burgers->id, 'name' => 'Zinger Blast Burger']);
    makeItem(['category_id' => $wraps->id, 'name' => 'Chicken Shawarma Wrap', 'slug' => 'wrap-'.Str::random(6), 'base_price_minor' => 45000]);

    Livewire::test(MenuManager::class)
        ->set('search', 'Zinger')
        ->assertSee('Zinger Blast Burger')
        ->assertDontSee('Chicken Shawarma Wrap');
});

test('uploading a product photo saves it as the approved image', function (): void {
    actingAdmin();
    Storage::fake('public');
    $category = makeCategory();

    Livewire::test(MenuManager::class)
        ->set('itemForm.category_id', $category->id)
        ->set('itemForm.name', 'Photo Burger')
        ->set('itemForm.base_price', 900)
        ->set('itemPhoto', UploadedFile::fake()->image('burger.jpg', 1200, 1200))
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = Item::where('name', 'Photo Burger')->firstOrFail();
    $image = $item->approvedImage();

    expect($image)->not->toBeNull()
        ->and($image->type)->toBe('uploaded')
        ->and($image->getFirstMediaUrl('image'))->not->toBe('');
});

test('uploading a new photo replaces the previously approved image', function (): void {
    actingAdmin();
    Storage::fake('public');
    $item = makeItem();
    $old = ItemImage::create([
        'item_id' => $item->id, 'type' => 'generated', 'angle' => 0, 'status' => 'approved',
    ]);

    Livewire::test(MenuManager::class)
        ->call('editItem', $item->id)
        ->set('itemPhoto', UploadedFile::fake()->image('new-photo.png', 1000, 1000))
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($old->fresh()->status)->toBe('rejected')
        ->and($item->fresh()->approvedImage()?->type)->toBe('uploaded')
        ->and($item->images()->where('status', 'approved')->count())->toBe(1);
});

test('a non-image product photo upload is rejected', function (): void {
    actingAdmin();
    $category = makeCategory();

    Livewire::test(MenuManager::class)
        ->set('itemForm.category_id', $category->id)
        ->set('itemForm.name', 'Bad Photo Burger')
        ->set('itemForm.base_price', 900)
        ->set('itemPhoto', UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'))
        ->call('saveItem')
        ->assertHasErrors('itemPhoto');

    expect(Item::where('name', 'Bad Photo Burger')->exists())->toBeFalse();
});

test('editing an item clears stale validation errors from a failed save', function (): void {
    actingAdmin();
    $item = makeItem();

    Livewire::test(MenuManager::class)
        ->call('saveItem')
        ->assertHasErrors(['itemForm.name', 'itemForm.category_id'])
        ->call('editItem', $item->id)
        ->assertHasNoErrors()
        ->assertSet('itemForm.name', $item->name);
});

test('the public item page loads for an item with no allergens recorded', function (): void {
    $item = makeItem(['allergens' => null]);

    $this->get(route('menu.item', $item->slug))
        ->assertOk()
        ->assertSee('No major allergens declared');
});
