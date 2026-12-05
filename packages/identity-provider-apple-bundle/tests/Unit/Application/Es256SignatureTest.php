<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\Es256Signature;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Es256Signature::class)]
#[CoversClass(TeamKeyUnusable::class)]
final class Es256SignatureTest extends TestCase
{
    public function testIntegersOf32BytesAreKept(): void
    {
        $r = str_repeat("\x11", 32);
        $s = str_repeat("\x22", 32);

        self::assertSame($r.$s, Es256Signature::fromDer(FakeApple::der($r, $s)));
    }

    public function testTheSignBytesAreDropped(): void
    {
        $r = str_repeat("\x81", 32);
        $s = str_repeat("\xff", 32);
        $der = FakeApple::der($r, $s);

        self::assertSame(72, \strlen($der));
        self::assertSame($r.$s, Es256Signature::fromDer($der));
    }

    public function testTheShortestSignatureIsRead(): void
    {
        self::assertSame(str_repeat("\x00", 31)."\x01".str_repeat("\x00", 31)."\x02", Es256Signature::fromDer("\x30\x06\x02\x01\x01\x02\x01\x02"));
    }

    public function testShortIntegersArePaddedOnTheLeft(): void
    {
        $r = "\x00\x00".str_repeat("\x01", 30);
        $s = "\x00".str_repeat("\x7f", 31);

        self::assertSame($r.$s, Es256Signature::fromDer(FakeApple::der($r, $s)));
    }

    #[DataProvider('malformed')]
    public function testWhatIsNotASignatureIsRefused(string $der): void
    {
        $this->expectExceptionObject(TeamKeyUnusable::signature());

        Es256Signature::fromDer($der);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        $valid = FakeApple::der(str_repeat("\x11", 32), str_repeat("\x22", 32));

        yield 'nothing' => [''];
        yield 'too short' => ["\x30\x06\x02\x01\x01\x02\x01"];
        yield 'not a sequence' => ["\x31".substr($valid, 1)];
        yield 'a sequence of another length' => ["\x30\x45".substr($valid, 2)];
        yield 'bytes after the sequence' => ["\x30".pack('C', \strlen($valid) - 1).substr($valid, 2)."\x00"];
        yield 'a first part that is not an integer' => ["\x30\x44\x03".substr($valid, 3)];
        yield 'a second part that is not an integer' => [substr($valid, 0, 36)."\x03".substr($valid, 37)];
        yield 'an empty integer' => ["\x30\x06\x02\x00\x02\x02\x01\x01"];
        yield 'an integer longer than the sequence' => ["\x30\x06\x02\x09\x01\x02\x01\x01"];
        yield 'a second integer cut short' => ["\x30\x06\x02\x01\x01\x02\x05\x01"];
        yield 'a second integer without its length' => ["\x30\x06\x02\x03\x01\x01\x01\x02"];
        yield 'a missing second integer' => ["\x30\x06\x02\x04\x01\x01\x01\x01"];
        yield 'an integer of 33 bytes' => [FakeApple::der("\x01".str_repeat("\x11", 32), str_repeat("\x22", 32))];
        yield 'a second integer of 33 bytes' => [FakeApple::der(str_repeat("\x11", 32), "\x01".str_repeat("\x22", 32))];
    }
}
