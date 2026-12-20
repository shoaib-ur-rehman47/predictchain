@props(['amount'])
{{ app(\App\Services\PricingService::class)->format((int) $amount) }}
