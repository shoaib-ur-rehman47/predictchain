<?php

declare(strict_types=1);

namespace App\Contracts;

/** Swappable SMS/WhatsApp driver. The webhook driver posts to a configured provider URL. */
interface SmsGateway
{
    public function send(string $phone, string $message): bool;

    public function driverName(): string;
}
