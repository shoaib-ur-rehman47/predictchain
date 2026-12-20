<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * JazzCash (Mobile Wallet / MPAY) — redirect flow.
 *
 * Charge: builds the merchant form payload the browser POSTs to
 * JazzCash. pp_Amount is in paisa (integer minor units), matching our
 * storage. Secure hash (JazzCash spec): sort the pp_ fields by key,
 * join their values with "&", prefix the integrity salt with "&", and
 * HMAC-SHA256 the result using the integrity salt as the key, uppercased.
 * The same computation verifies the callback: JazzCash POSTs the result
 * back to pp_ReturnURL with pp_SecureHash.
 *
 * Endpoints and mode come from config/payment.php (JAZZCASH_MODE=sandbox|live).
 * Before going live, confirm the hash field order against the JazzCash
 * merchant portal for your account — see docs/slice-3-pos-sales-kitchen.md.
 */
final class JazzCashGateway implements PaymentGateway
{
    public function gatewayName(): string
    {
        return 'jazzcash';
    }

    public function supportsMethod(string $method): bool
    {
        return $method === 'jazzcash';
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config('payment.gateways.jazzcash.'.$key, $default);
    }

    public function formUrl(): string
    {
        return (string) $this->config('form_url');
    }

    /** HMAC-SHA256 secure hash over the sorted pp_ fields, salt as key. */
    public function secureHash(array $fields): string
    {
        $salt = (string) $this->config('integrity_salt');
        $values = $fields;
        unset($values['pp_SecureHash']);
        ksort($values);
        $string = $salt.'&'.implode('&', array_map(strval(...), array_values($values)));

        return strtoupper(hash_hmac('sha256', $string, $salt));
    }

    public function charge(Order $order, Payment $payment, array $options = []): PaymentResult
    {
        $now = now(config('predictchain.timezone'));
        $fields = [
            'pp_Version' => '1.1',
            'pp_TxnType' => 'MPAY',
            'pp_Language' => 'EN',
            'pp_MerchantID' => (string) $this->config('merchant_id'),
            'pp_Password' => (string) $this->config('password'),
            'pp_TxnRefNo' => $payment->reference ?? 'JC-'.$order->order_number,
            'pp_Amount' => (string) $payment->amount_minor,
            'pp_TxnCurrency' => (string) config('predictchain.currency', 'PKR'),
            'pp_TxnDateTime' => $now->format('YmdHis'),
            'pp_TxnExpiryDateTime' => $now->copy()->addMinutes(30)->format('YmdHis'),
            'pp_BillReference' => $order->order_number,
            'pp_Description' => 'PredictChain order '.$order->order_number,
            'pp_ReturnURL' => (string) $this->config('return_url'),
        ];
        $fields['pp_SecureHash'] = $this->secureHash($fields);

        return PaymentResult::pending(
            reference: $fields['pp_TxnRefNo'],
            redirectUrl: $this->formUrl(),
            raw: ['form_url' => $this->formUrl(), 'form_fields' => $fields],
        );
    }

    public function refund(Payment $payment, int $amountMinor, ?string $reason = null): PaymentResult
    {
        // JazzCash has no self-serve refund API on the MPAY flow; refunds
        // are processed from the JazzCash merchant portal and recorded here.
        Log::info('JazzCash refund requested via portal', ['payment' => $payment->id, 'amount_minor' => $amountMinor]);

        return new PaymentResult(
            status: 'pending',
            reference: $payment->reference,
            raw: ['amount_minor' => $amountMinor, 'reason' => $reason],
            message: 'Refund must be completed in the JazzCash merchant portal, then marked refunded here.',
        );
    }

    public function verifyWebhook(Request $request): bool
    {
        $posted = $request->all();
        $hash = $posted['pp_SecureHash'] ?? null;
        if (! is_string($hash) || $hash === '') {
            return false;
        }

        return hash_equals($this->secureHash($posted), strtoupper($hash));
    }

    public function parseWebhook(Request $request): array
    {
        $data = $request->all();

        return [
            'event_id' => ($data['pp_TxnRefNo'] ?? null).':'.($data['pp_RetreivalReferenceNo'] ?? ''),
            'event_type' => 'jazzcash.callback',
            'reference' => $data['pp_TxnRefNo'] ?? null,
            'order_number' => $data['pp_BillReference'] ?? null,
            'amount_minor' => (int) ($data['pp_Amount'] ?? 0),
            'status' => ($data['pp_ResponseCode'] ?? null) === '000' ? 'succeeded' : 'failed',
            'raw' => $data,
        ];
    }
}
