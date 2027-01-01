<?php

declare(strict_types=1);

use App\Livewire\Admin\StaffManager;
use App\Models\User;
use Livewire\Livewire;

test('admin can add a staff member', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Livewire::actingAs($admin)->test(StaffManager::class)
        ->call('newStaff')
        ->assertDispatched('scroll-to-edit-form')
        ->set('form.name', 'New Rider')
        ->set('form.email', 'rider2@predictchain.pk')
        ->set('form.password', 'secret-password')
        ->set('form.role', 'rider')
        ->call('saveUser')
        ->assertHasNoErrors();

    $user = User::where('email', 'rider2@predictchain.pk')->first();
    expect($user)->not->toBeNull()
        ->and($user->role)->toBe('rider')
        ->and($user->is_active)->toBeTrue()
        ->and($user->hasRole('rider'))->toBeTrue();
});
