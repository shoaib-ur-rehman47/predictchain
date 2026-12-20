<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * Immutable outcome of a gateway call. Status vocabulary is gateway
 * neutral so callers never branch on provider-specific strings.
 */
final readonly class PaymentResult
{
    /** @param array<string, mixed> $raw Provider response, stored on the Payment row for audit. */
    public function __construct(
        public string $status, // succeeded | pending | failed | refunded | requires_action
        public ?string $reference = null,
        public ?string $redirectUrl = null,
        public array $raw = [],
        public ?string $message = null,
    ) {}

    public function isSucceeded(): bool
    {
        return $this->status === 'succeeded';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public static function succeeded(?string $reference, array $raw = []): self
    {
        return new self('succeeded', $reference, null, $raw);
    }

    public static function pending(?string $reference, ?string $redirectUrl = null, array $raw = []): self
    {
        return new self('pending', $reference, $redirectUrl, $raw);
    }

    public static function failed(?string $message, array $raw = []): self
    {
        return new self('failed', null, null, $raw, $message);
    }
}
