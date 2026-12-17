<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

/**
 * Where the requests go: PayPal's sandbox, whose accounts and money are made up, or its live service.
 */
enum PayPalEnvironment: string
{
    case Sandbox = 'sandbox';
    case Live = 'live';

    public function base(): string
    {
        return match ($this) {
            self::Sandbox => 'https://api-m.sandbox.paypal.com',
            self::Live => 'https://api-m.paypal.com',
        };
    }
}
