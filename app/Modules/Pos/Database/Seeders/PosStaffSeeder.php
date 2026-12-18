<?php

namespace App\Modules\Pos\Database\Seeders;

use App\Models\User;
use App\Modules\Pos\Support\PosPin;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Demo POS roles and staff: a Store Manager and two Cashiers, linked to a store, each with a till PIN.
 *
 * Run after PosDemoSeeder (it needs a store):
 * php artisan db:seed --class="App\Modules\Pos\Database\Seeders\PosStaffSeeder"
 *
 * Safe to run more than once. Roles get their permissions only when first created,
 * so changes made later on the Roles page are kept. Not run in production.
 */
class PosStaffSeeder extends Seeder
{
    private const PASSWORD = 'PosDemo#2026';

    private const STORE_CODE = 'MAIN';

    private const ROLES = [
        'store-manager' => [
            'Store Manager',
            'Runs a store: sells, gives discounts, changes prices, does returns and voids, closes shifts, sees sales reports and manages stock.',
            '#7c3aed',
            [
                'dashboard.view',
                'pos.sell', 'pos.oversell', 'pos.discount', 'pos.price_override', 'pos.refund', 'pos.void', 'pos.shift.close', 'pos.reports',
                'catalog.view', 'catalog.create', 'catalog.edit',
                'inventory.view', 'inventory.adjust',
                'stores.view',
                'customers.view', 'customers.create',
            ],
        ],
        'cashier' => [
            'Cashier',
            'Sells at the till. Discounts, price changes, returns, voids and closing the shift need a Store Manager.',
            '#0891b2',
            ['pos.sell'],
        ],
    ];

    /** [email, name, role, PIN] */
    private const PEOPLE = [
        ['manager.main@example.com', 'Ravi Kumar', 'store-manager', '1111'],
        ['cashier1.main@example.com', 'Priya Sharma', 'cashier', '2222'],
        ['cashier2.main@example.com', 'Arun Mehta', 'cashier', '3333'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('PosStaffSeeder skipped: it creates demo logins and PINs, so it does not run in production.');

            return;
        }

        $store = Store::query()->where('code', self::STORE_CODE)->first() ?? Store::query()->orderBy('id')->first();
        if (! $store) {
            $this->command?->error('No store found. Run PosDemoSeeder first, or create a store in the admin panel.');

            return;
        }

        $this->seedRoles();

        $rows = [];
        foreach (self::PEOPLE as [$email, $name, $role, $pin]) {
            $user = User::query()->firstOrNew(['email' => $email]);
            $isNew = ! $user->exists;
            $user->forceFill([
                'name' => $name,
                'status' => 'active',
                'email_verified_at' => $user->email_verified_at ?? now(),
            ] + ($isNew ? ['password' => Hash::make(self::PASSWORD)] : []))->save();

            $user->syncRoles([$role]);
            $store->users()->syncWithoutDetaching([$user->id]);

            if ($user->pos_pin_hash === null) {
                PosPin::set($user, $pin);
            }

            $rows[] = [$name, $email, $isNew ? self::PASSWORD : '(unchanged)', self::ROLES[$role][0], $pin, $store->code];
        }

        $store->touch(); // tills pick up the new staff on their next sync
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->table(['Name', 'Login', 'Password', 'Role', 'Till PIN', 'Store'], $rows);
        $this->command?->warn('Demo PINs: change them on the store page before real use. A PIN that already existed was left as it was.');
    }

    private function seedRoles(): void
    {
        $all = Permission::query()->pluck('name');

        foreach (self::ROLES as $name => [$label, $description, $color, $permissions]) {
            $role = Role::findOrCreate($name, 'web');
            $isNew = $role->wasRecentlyCreated || $role->permissions()->count() === 0;
            $role->update(['display_name' => $role->display_name ?: $label, 'description' => $role->description ?: $description, 'color' => $role->color ?: $color]);

            if ($isNew) {
                $missing = collect($permissions)->diff($all);
                if ($missing->isNotEmpty()) {
                    $this->command?->warn('Missing permissions (run php artisan module:sync first): '.$missing->implode(', '));
                }
                $role->syncPermissions($all->intersect($permissions)->values());
            }
        }
    }
}
