<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Erase one customer's personal data (GDPR-style right to erasure).
 *
 * Usage:
 *   php artisan customers:delete 03001234567
 *   php artisan customers:delete 12 --force
 *
 * What happens, inside one transaction:
 *   - the customer's addresses are deleted;
 *   - their promo redemptions are kept for reporting but unlinked
 *     (customer_id -> null);
 *   - their orders are KEPT for accounting/tax, but anonymised:
 *     customer_id -> null, name -> "Deleted customer", phone/address/
 *     special note -> null. Order items, payments and status history
 *     contain no personal data after this;
 *   - a linked user account (if any) is anonymised and deactivated,
 *     never deleted outright, so staff audit rows keep a valid user id;
 *   - the customer row itself is force-deleted (it uses SoftDeletes,
 *     and erasure means erasure).
 *
 * Without --force the command asks for confirmation and prints exactly
 * what will happen first. The action is written to the activity log
 * before the row disappears.
 */
final class DeleteCustomerData extends Command
{
    protected $signature = 'customers:delete
        {identifier : Customer id, phone number, or email address}
        {--force : Skip the confirmation prompt}';

    protected $description = 'Erase one customer\'s personal data; orders are kept anonymised for accounting (GDPR right to erasure).';

    public function handle(): int
    {
        $customer = $this->findCustomer((string) $this->argument('identifier'));

        if ($customer === null) {
            $this->error('No customer found for that id, phone, or email.');

            return self::FAILURE;
        }

        $customer->loadCount(['addresses', 'orders']);

        $this->line("Customer #{$customer->id}: {$customer->name} ({$customer->phone})");
        $this->line("  Addresses to delete: {$customer->addresses_count}");
        $this->line("  Orders to anonymise (kept for accounting): {$customer->orders_count}");
        $this->line('  The customer row itself will be permanently deleted.');

        if (! $this->option('force') && ! $this->confirm('Erase this customer\'s personal data? This cannot be undone.', false)) {
            $this->info('Aborted — nothing was changed.');

            return self::SUCCESS;
        }

        $counts = DB::transaction(function () use ($customer): array {
            $orders = $customer->orders()->get();

            foreach ($orders as $order) {
                $order->update([
                    'customer_id' => null,
                    'customer_name' => 'Deleted customer',
                    'customer_phone' => null,
                    'delivery_address' => null,
                    'special_note' => null,
                ]);
            }

            $redemptions = $customer->orders()->with('promoRedemptions')->get()
                ->flatMap->promoRedemptions;
            foreach ($redemptions as $redemption) {
                $redemption->update(['customer_id' => null]);
            }

            $addressesDeleted = $customer->addresses()->delete();

            $user = $customer->user;
            if ($user !== null) {
                $user->update([
                    'name' => 'Deleted customer',
                    'email' => 'deleted-'.$customer->id.'-'.Str::random(8).'@deleted.invalid',
                    'phone' => null,
                    'password' => Hash::make(Str::random(32)),
                    'is_active' => false,
                ]);
            }

            ActivityLog::record('customers.data_deleted', $customer, [
                'orders_anonymised' => $orders->count(),
                'addresses_deleted' => $addressesDeleted,
            ]);

            $customer->forceDelete();

            return [
                'orders' => $orders->count(),
                'redemptions' => $redemptions->count(),
                'addresses' => $addressesDeleted,
            ];
        });

        $this->info("Erased customer #{$customer->id}: {$counts['addresses']} addresses deleted, ".
            "{$counts['orders']} orders anonymised, {$counts['redemptions']} redemptions unlinked.");

        return self::SUCCESS;
    }

    private function findCustomer(string $identifier): ?Customer
    {
        if (ctype_digit($identifier)) {
            return Customer::query()->where('id', (int) $identifier)
                ->orWhere('phone', $identifier)
                ->first();
        }

        if (str_contains($identifier, '@')) {
            return Customer::query()->where('email', $identifier)->first();
        }

        return Customer::query()->where('phone', $identifier)->first();
    }
}
