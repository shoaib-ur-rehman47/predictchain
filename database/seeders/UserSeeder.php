<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Demo passwords are for local development only. Change them before going live.
        $branch = Branch::where('slug', 'gulshan-main')->first();

        $permissions = [
            'menu.manage', 'orders.manage', 'orders.view.own', 'pos.use', 'kitchen.view',
            'customers.view', 'staff.manage', 'reports.view', 'settings.manage',
            'promotions.manage', 'refunds.process', 'discounts.approve',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }

        $roles = [
            'admin' => $permissions,
            'sales' => ['orders.view.own', 'pos.use', 'customers.view'],
            'kitchen' => ['kitchen.view'],
            'rider' => ['orders.view.own'],
            'customer' => [],
        ];
        foreach ($roles as $role => $perms) {
            Role::firstOrCreate(['name' => $role])->syncPermissions($perms);
        }

        $users = [
            ['name' => 'Admin User', 'email' => 'admin@predictchain.pk', 'role' => 'admin', 'phone' => '03001234567'],
            ['name' => 'Sara Sales', 'email' => 'sales@predictchain.pk', 'role' => 'sales', 'phone' => '03012345678', 'commission_rate' => 2.00],
            ['name' => 'Bilal Sales', 'email' => 'sales2@predictchain.pk', 'role' => 'sales', 'phone' => '03023456789', 'commission_rate' => 2.00],
            ['name' => 'Kitchen Lead', 'email' => 'kitchen@predictchain.pk', 'role' => 'kitchen', 'phone' => '03034567890'],
            ['name' => 'Rider One', 'email' => 'rider@predictchain.pk', 'role' => 'rider', 'phone' => '03045678901'],
        ];
        foreach ($users as $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('password'),
                    'phone' => $data['phone'],
                    'role' => $data['role'],
                    'branch_id' => $branch?->id,
                    'pin_hash' => Hash::make('1234'),
                    'is_active' => true,
                    'commission_rate' => $data['commission_rate'] ?? 0,
                ],
            );
            $user->assignRole($data['role']);
        }
    }
}
