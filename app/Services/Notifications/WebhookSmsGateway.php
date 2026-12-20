<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Contracts\SmsGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Generic webhook SMS/WhatsApp driver. The provider URL, token and the
 * JSON payload shape are configured in admin settings (encrypted token),
 * so swapping providers is a settings change, not a deploy.
 * Payload placeholders: {phone}, {message}.
 */
final class WebhookSmsGateway implements SmsGateway
{
    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly string $channel = 'sms',
    ) {}

    public function driverName(): string
    {
        return 'webhook-'.$this->channel;
    }

    public function send(string $phone, string $message): bool
    {
        if ($this->url === '') {
            Log::warning('SMS not configured; message dropped', ['phone' => $phone]);

            return false;
        }

        $response = Http::withToken($this->token)
            ->timeout(15)
            ->post($this->url, ['phone' => $phone, 'message' => $message, 'channel' => $this->channel]);

        if (! $response->successful()) {
            Log::error('SMS webhook failed', ['status' => $response->status(), 'body' => $response->body()]);

            return false;
        }

        return true;
    }
}
