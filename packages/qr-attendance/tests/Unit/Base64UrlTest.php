<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit;

use Phil\QrAttendance\Base64Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Base64Url::class)]
final class Base64UrlTest extends TestCase
{
    public function testWritesUrlSafeWithoutPadding(): void
    {
        self::assertSame('-_8', Base64Url::encode("\xFB\xFF"));
        self::assertSame('YQ', Base64Url::encode('a'));
    }

    public function testReadsBackWhatItWrites(): void
    {
        $bytes = random_bytes(33);

        self::assertSame($bytes, Base64Url::decode(Base64Url::encode($bytes)));
        self::assertSame('', Base64Url::decode(''));
    }

    public function testRefusesAnotherAlphabetOrPadding(): void
    {
        self::assertNull(Base64Url::decode('YQ=='));
        self::assertNull(Base64Url::decode('+/8'));
        self::assertNull(Base64Url::decode('a~b'));
    }
}
