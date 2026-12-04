<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\AddressHasher;
use Phil\Invitations\EmailAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddressHasher::class)]
final class AddressHasherTest extends TestCase
{
    private const string KEY = 'k1-0123456789abcdef0123456789abcdef';

    private const string OLD_KEY = 'k0-0123456789abcdef0123456789abcdef';

    public function testTheAddressIsHashedApartFromTheTokens(): void
    {
        $tokens = new TokenHasher(self::KEY);
        $hasher = new AddressHasher($tokens);
        $address = EmailAddress::of('Ada@Example.org');

        self::assertSame($tokens->hash("phil/invitations/address\0ada@example.org"), $hasher->hash($address));
        self::assertNotSame($tokens->hash('ada@example.org'), $hasher->hash($address));
        self::assertSame($hasher->hash($address), $hasher->hash(EmailAddress::of('ada@EXAMPLE.ORG')));
        self::assertTrue($hasher->matches($hasher->hash($address), $address));
        self::assertFalse($hasher->matches($hasher->hash($address), EmailAddress::of('bob@example.org')));
    }

    public function testAnOldKeyStillFindsTheAddress(): void
    {
        $address = EmailAddress::of('ada@example.org');
        $old = new AddressHasher(new TokenHasher(self::OLD_KEY))->hash($address);
        $rotated = new AddressHasher(new TokenHasher(self::KEY, self::OLD_KEY));

        self::assertTrue($rotated->matches($old, $address));
        self::assertSame([$rotated->hash($address), $old], $rotated->candidates($address));
    }
}
