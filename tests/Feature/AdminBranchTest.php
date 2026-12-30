<?php

declare(strict_types=1);

use App\Livewire\Admin\BranchManager;
use App\Models\User;
use Livewire\Livewire;

test('saving a branch keeps it active and listed on locations', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $branch = makeBranch();

    Livewire::actingAs($admin)->test(BranchManager::class)
        ->call('saveBranch')
        ->assertHasNoErrors();

    expect($branch->fresh()->is_active)->toBeTrue()
        ->and($branch->fresh()->accepts_delivery)->toBeTrue()
        ->and($branch->fresh()->accepts_pickup)->toBeTrue()
        ->and($branch->fresh()->accepts_dine_in)->toBeTrue();

    $this->get('/locations')->assertOk()->assertSee($branch->name);
});
