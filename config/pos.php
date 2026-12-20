<?php

declare(strict_types=1);

return [
    // Minutes after which a kitchen ticket turns "late" (red + alert).
    'kitchen_late_minutes' => (int) env('POS_KITCHEN_LATE_MINUTES', 15),

    // Kiosk: seconds of inactivity before the cart resets.
    'kiosk_idle_seconds' => (int) env('POS_KIOSK_IDLE_SECONDS', 90),

    // Seconds between kitchen board refreshes (Livewire poll).
    'kitchen_poll_seconds' => (int) env('POS_KITCHEN_POLL_SECONDS', 10),

    // Discount percent a salesperson may apply without a manager PIN.
    // Mirrors config/predictchain.php; keep the two in sync.
    'max_discount_percent_without_pin' => (float) env('PREDICTCHAIN_MAX_DISCOUNT_NO_PIN', 10.0),

    // Cash drawer kick: when true the POS dispatches a browser event the
    // receipt printer driver listens for (ESC/POS drawer-kick command).
    'cash_drawer_enabled' => env('POS_CASH_DRAWER_ENABLED', true),

    // Offline queue: localStorage key + how many queued orders the sync
    // endpoint accepts in one batch.
    'offline_queue_key' => 'predictchain-pos-queue-v1',
    'offline_sync_batch_max' => 50,

    // Counter token numbers are zero-padded to this width (001, 002, …).
    'token_pad' => 3,
];
