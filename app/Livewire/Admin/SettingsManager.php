<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Setting;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings, grouped: branding, currency, notifications, printers, language,
 * image generation. Secrets (gateway keys, SMS token) are stored encrypted
 * and are never echoed back into the form — the field shows as blank with
 * a "saved" hint, and blank means "keep the current value".
 */
#[Layout('admin.layout')]
#[Title('Settings — PredictChain Admin')]
final class SettingsManager extends Component
{
    public array $form = [];

    public array $savedSecrets = [];

    public string $notice = '';

    private const GROUPS = [
        'branding' => [
            'brand.name' => ['label' => 'Restaurant name', 'type' => 'text'],
            'brand.tagline' => ['label' => 'Tagline', 'type' => 'text'],
            'brand.primary_color' => ['label' => 'Primary colour (hex)', 'type' => 'text'],
            'brand.logo_url' => ['label' => 'Logo URL', 'type' => 'text'],
        ],
        'currency' => [
            'currency.code' => ['label' => 'Currency code', 'type' => 'text'],
            'currency.symbol' => ['label' => 'Currency symbol', 'type' => 'text'],
            'currency.tax_percent' => ['label' => 'Default tax %', 'type' => 'number'],
            'currency.service_charge_percent' => ['label' => 'Service charge %', 'type' => 'number'],
        ],
        'notifications' => [
            'sms.webhook_url' => ['label' => 'SMS/WhatsApp webhook URL', 'type' => 'text'],
            'sms.webhook_token' => ['label' => 'SMS webhook token', 'type' => 'secret'],
            'sms.channel' => ['label' => 'SMS channel (sms / whatsapp)', 'type' => 'text'],
            'notify.order_email' => ['label' => 'Orders notification email', 'type' => 'text'],
        ],
        'payments' => [
            'payment.stripe_secret' => ['label' => 'Stripe secret key', 'type' => 'secret'],
            'payment.jazzcash_password' => ['label' => 'JazzCash password', 'type' => 'secret'],
            'payment.easypaisa_hash_key' => ['label' => 'Easypaisa hash key', 'type' => 'secret'],
        ],
        'printers' => [
            'printer.receipt_name' => ['label' => 'Receipt printer name', 'type' => 'text'],
            'printer.kitchen_name' => ['label' => 'Kitchen printer name', 'type' => 'text'],
            'printer.paper_width_mm' => ['label' => 'Receipt paper width (mm)', 'type' => 'number'],
        ],
        'language' => [
            'locale.default' => ['label' => 'Default locale (en / ur)', 'type' => 'text'],
            'locale.rtl' => ['label' => 'RTL for Urdu (1 / 0)', 'type' => 'text'],
        ],
        'images' => [
            'image.style_lock' => ['label' => 'Brand style lock (appended to every image prompt)', 'type' => 'textarea'],
            'image.driver' => ['label' => 'Image driver (fake / openai / stability / replicate)', 'type' => 'text'],
            'image.openai_key' => ['label' => 'OpenAI API key', 'type' => 'secret'],
            'image.stability_key' => ['label' => 'Stability API key', 'type' => 'secret'],
            'image.replicate_token' => ['label' => 'Replicate API token', 'type' => 'secret'],
        ],
    ];

    public function mount(): void
    {
        Gate::authorize('viewAny', Setting::class);
        $stored = Setting::allAsArray();
        foreach (self::GROUPS as $fields) {
            foreach ($fields as $key => $meta) {
                if ($meta['type'] === 'secret') {
                    $this->savedSecrets[$key] = isset($stored[$key]) && $stored[$key] !== '';
                    $this->form[$key] = '';
                } else {
                    $this->form[$key] = $stored[$key] ?? $this->defaultFor($key);
                }
            }
        }
    }

    private function defaultFor(string $key): string
    {
        return match ($key) {
            'brand.name' => (string) config('predictchain.name', 'PredictChain'),
            'brand.tagline' => 'Real fire. Real fast.',
            'brand.primary_color' => '#E63B2E',
            'currency.code' => (string) config('predictchain.currency', 'PKR'),
            'currency.symbol' => (string) config('predictchain.currency_symbol', 'Rs'),
            'currency.tax_percent' => (string) config('predictchain.tax_percent', 16),
            'currency.service_charge_percent' => (string) config('predictchain.service_charge_percent', 0),
            'printer.paper_width_mm' => '80',
            'locale.default' => 'en',
            'locale.rtl' => '1',
            'sms.channel' => 'sms',
            'image.driver' => (string) config('image-generation.driver', 'fake'),
            'image.style_lock' => (string) config('image-generation.style_lock', ''),
            default => '',
        };
    }

    public function save(): void
    {
        Gate::authorize('update', Setting::class);
        $this->validate([
            'form.brand.primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.currency.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'form.currency.service_charge_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'form.locale.default' => ['nullable', 'in:en,ur'],
            'form.image.driver' => ['nullable', 'in:fake,openai,stability,replicate'],
        ]);

        foreach (self::GROUPS as $group => $fields) {
            foreach ($fields as $key => $meta) {
                $value = $this->form[$key] ?? '';
                if ($meta['type'] === 'secret') {
                    if ($value === '') {
                        continue; // blank secret = keep the stored one
                    }
                    Setting::set($key, $value, true, $group);
                    $this->savedSecrets[$key] = true;
                    $this->form[$key] = '';
                } else {
                    Setting::set($key, (string) $value, false, $group);
                }
            }
        }

        $this->notice = 'Settings saved. Secrets are stored encrypted and are never shown again.';
    }

    public function render()
    {
        return view('livewire.admin.settings-manager', [
            'groups' => self::GROUPS,
            'savedSecrets' => $this->savedSecrets,
        ]);
    }
}
