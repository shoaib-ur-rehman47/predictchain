<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\SmsGateway;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OrderConfirmed;
use App\Notifications\OrderStatusUpdated;
use App\Services\Notifications\WebhookSmsGateway;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

/**
 * Fan-out for order notifications: mail + database for account holders,
 * SMS/WhatsApp via the configured webhook driver for guests and phone
 * orders. Callers never touch channels directly.
 */
final class NotificationService
{
    public function orderConfirmed(Order $order): void
    {
        $this->notifyOrder($order, new OrderConfirmed($order));
    }

    public function orderStatusUpdated(Order $order, string $previousStatus): void
    {
        $this->notifyOrder($order, new OrderStatusUpdated($order, $previousStatus));
    }

    private function notifyOrder(Order $order, mixed $notification): void
    {
        $customer = $order->customer;
        $user = $customer?->user;

        if ($user !== null) {
            $user->notify($notification);
        }

        // Guests / phone orders get SMS if a phone number and a driver exist.
        $phone = $customer?->phone;
        if ($phone !== null && $phone !== '') {
            $this->smsGateway()->send($phone, $notification->toSms());
        }

        // Admins + the assigned salesperson see it in the database feed.
        // Query only roles that actually exist: User::role() throws
        // RoleDoesNotExist when a role has not been seeded (e.g. a fresh
        // install or a test that transitions an order without seeding
        // roles), and a notification must never 500 an order transition.
        $existingRoles = Role::query()
            ->whereIn('name', ['admin', 'sales'])
            ->pluck('name')
            ->all();
        $staff = $existingRoles === []
            ? collect()
            : User::role($existingRoles)
                ->when($order->branch_id, fn ($q) => $q->where('branch_id', $order->branch_id))
                ->where('is_active', true)
                ->get();
        Notification::send($staff, $notification);
    }

    public function smsGateway(): SmsGateway
    {
        return new WebhookSmsGateway(
            url: (string) (Setting::get('sms.webhook_url', '') ?? ''),
            token: (string) (Setting::get('sms.webhook_token', '') ?? ''),
            channel: (string) (Setting::get('sms.channel', 'sms') ?? 'sms'),
        );
    }
}
