<?php

declare(strict_types=1);

use App\Livewire\Admin\BranchManager;
use App\Livewire\Admin\MenuManager;
use App\Models\User;
use Livewire\Livewire;

test('editing an item loads its values and scrolls to the form', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $item = makeItem(['name' => 'Scroll Burger']);

    Livewire::actingAs($admin)->test(MenuManager::class)
        ->call('editItem', $item->id)
        ->assertSet('editingItemId', $item->id)
        ->assertSet('itemForm.name', 'Scroll Burger')
        ->assertDispatched('scroll-to-edit-form');
});

test('selecting a branch loads its values and scrolls to the form', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $branch = makeBranch(['name' => 'Scroll Branch']);

    Livewire::actingAs($admin)->test(BranchManager::class)
        ->call('selectBranch', $branch->id, true)
        ->assertSet('branchId', $branch->id)
        ->assertSet('branchForm.name', 'Scroll Branch')
        ->assertDispatched('scroll-to-edit-form');
});
