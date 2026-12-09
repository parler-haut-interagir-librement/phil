<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Infrastructure;

use Phil\IpAnonymizer\Truncation;
use Phil\RateLimitBundle\Infrastructure\IpAnonymizer\TruncatedClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TruncatedClient::class)]
final class TruncatedClientTest extends TestCase
{
    public function testAnAddressBecomesItsNetwork(): void
    {
        $client = new TruncatedClient(new Truncation(16, 32));

        self::assertSame('203.0.0.0', $client->anonymize('203.0.113.7'));
        self::assertSame('2001:db8::', $client->anonymize('2001:db8:1:2::7'));
    }

    public function testATextThatIsNoAddressIsDropped(): void
    {
        self::assertNull(new TruncatedClient(new Truncation())->anonymize('alice@example.com'));
    }
}
