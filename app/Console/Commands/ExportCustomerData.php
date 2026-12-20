<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Export one customer's personal data as JSON (GDPR-style data portability).
 *
 * Usage:
 *   php artisan customers:export 12
 *   php artisan customers:export 03001234567
 *   php artisan customers:export ayesha@example.com --path=storage/app/exports
 *
 * The identifier is a customer id, phone number, or email address. The
 * export contains the customer's own profile, addresses, orders (with
 * items, payments and status history) and promo redemptions — and
 * nothing belonging to anyone else. The file is written to the local
 * disk (storage/app/exports by default) and the path is printed; it is
 * the operator's job to hand it to the customer over a secure channel.
 */
final class ExportCustomerData extends Command
{
    protected $signature = 'customers:export
        {identifier : Customer id, phone number, or email address}
        {--path= : Directory to write the export file to (default: storage/app/exports)}';

    protected $description = 'Export one customer\'s personal data as JSON (GDPR data portability).';

    public function handle(): int
    {
        $customer = $this->findCustomer((string) $this->argument('identifier'));

        if ($customer === null) {
            $this->error('No customer found for that id, phone, or email.');

            return self::FAILURE;
        }

        $customer->load(['addresses', 'orders.items.addons', 'orders.payments', 'orders.statusHistory', 'orders.promoRedemptions']);

        $data = [
            'exported_at' => now()->toIso8601String(),
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'notes' => $customer->notes,
                'created_at' => $customer->created_at?->toIso8601String(),
            ],
            'addresses' => $customer->addresses->map(fn ($a): array => [
                'label' => $a->label,
                'address_line' => $a->address_line,
                'area' => $a->area,
                'city' => $a->city,
                'latitude' => $a->latitude !== null ? (float) $a->latitude : null,
                'longitude' => $a->longitude !== null ? (float) $a->longitude : null,
                'is_default' => $a->is_default,
            ])->all(),
            'orders' => $customer->orders->map(fn ($o): array => [
                'order_number' => $o->order_number,
                'channel' => $o->channel->value,
                'fulfillment' => $o->fulfillment->value,
                'status' => $o->status->value,
                'customer_name' => $o->customer_name,
                'customer_phone' => $o->customer_phone,
                'delivery_address' => $o->delivery_address,
                'subtotal_minor' => $o->subtotal_minor,
                'tax_minor' => $o->tax_minor,
                'discount_minor' => $o->discount_minor,
                'delivery_fee_minor' => $o->delivery_fee_minor,
                'total_minor' => $o->total_minor,
                'promo_code' => $o->promo_code,
                'created_at' => $o->created_at->toIso8601String(),
                'items' => $o->items->map(fn ($i): array => [
                    'name' => $i->name,
                    'quantity' => $i->quantity,
                    'unit_price_minor' => $i->unit_price_minor,
                    'line_total_minor' => $i->line_total_minor,
                    'addons' => $i->addons->map(fn ($a): array => ['name' => $a->name, 'price_minor' => $a->price_minor])->all(),
                ])->all(),
                'payments' => $o->payments->map(fn ($p): array => [
                    'method' => $p->method->value,
                    'gateway' => $p->gateway,
                    'status' => $p->status->value,
                    'amount_minor' => $p->amount_minor,
                    'currency' => $p->currency,
                ])->all(),
                'status_history' => $o->statusHistory->map(fn ($h): array => [
                    'from_status' => $h->from_status,
                    'to_status' => $h->to_status,
                    'at' => $h->created_at->toIso8601String(),
                ])->all(),
            ])->all(),
            'promo_redemptions' => $customer->orders->flatMap->promoRedemptions->map(fn ($r): array => [
                'promotion_id' => $r->promotion_id,
                'order_id' => $r->order_id,
                'discount_minor' => $r->discount_minor,
                'redeemed_at' => $r->created_at->toIso8601String(),
            ])->values()->all(),
        ];

        $directory = trim((string) ($this->option('path') ?? '')) ?: 'exports';
        $filename = "customer-{$customer->id}-".now()->format('Ymd-His').'.json';
        $relativePath = $directory.'/'.$filename;

        Storage::disk('local')->put($relativePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        ActivityLog::record('customers.data_exported', $customer, [
            'orders' => count($data['orders']),
            'addresses' => count($data['addresses']),
        ]);

        $this->info("Exported customer #{$customer->id} ({$customer->name}) — ".
            count($data['orders']).' orders, '.count($data['addresses']).' addresses.');
        $this->line('File: '.Storage::disk('local')->path($relativePath));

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
