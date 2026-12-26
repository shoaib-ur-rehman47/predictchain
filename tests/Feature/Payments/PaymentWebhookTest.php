<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;

describe('payment webhooks', function (): void {


    it('rejects a JazzCash callback with a bad secure hash', function (): void {
        config([
            'payment.gateways.jazzcash.merchant_id' => 'M1',
            'payment.gateways.jazzcash.integrity_salt' => 'salt',
        ]);

        $this->post('/webhooks/payments/jazzcash', [
            'pp_TxnRefNo' => 'JC-1',
            'pp_ResponseCode' => '000',
            'pp_SecureHash' => 'DEADBEEF',
        ])->assertUnauthorized();
    });

    it('returns 404 for an unknown gateway', function (): void {
        $this->postJson('/webhooks/payments/bitcoin', [])->assertNotFound();
    });
});
