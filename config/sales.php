<?php

declare(strict_types=1);

return [
    // Default commission rate (percent of completed order totals) when a
    // salesperson has no personal rate on their user record.
    'commission_rate' => (float) env('SALES_COMMISSION_RATE', 2.0),

    // Monthly sales target in minor units (0 = no target tracking).
    'monthly_target_minor' => (int) env('SALES_MONTHLY_TARGET_MINOR', 0),
];
