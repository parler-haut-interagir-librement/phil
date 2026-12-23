<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

/**
 * The DNS of `example.com` as a newsletter needs it: SPF, a DKIM key at the selector `s1` and DMARC.
 */
final class SenderDns
{
    /**
     * @return array<string, list<string>>
     */
    public static function records(): array
    {
        return [
            'example.com' => ['v=spf1 mx -all'],
            's1._domainkey.example.com' => ['v=DKIM1; k=ed25519; p='.base64_encode(str_repeat('k', 32))],
            '_dmarc.example.com' => ['v=DMARC1; p=quarantine; rua=mailto:dmarc@example.com'],
        ];
    }
}
