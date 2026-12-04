<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit;

use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\KeyId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyId::class)]
#[CoversClass(InvalidQrAttendance::class)]
final class KeyIdTest extends TestCase
{
    public function testKeepsAValidName(): void
    {
        self::assertSame('k2026', KeyId::of('k2026')->value);
        self::assertSame(str_repeat('a', 16), KeyId::of(str_repeat('a', 16))->value);
        self::assertSame('7', KeyId::of('7')->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'seventeen characters' => [str_repeat('a', 17)];
        yield 'uppercase' => ['Key'];
        yield 'separator' => ['k~1'];
        yield 'trailing line feed' => ["k1\n"];
        yield 'leading line feed' => ["\nk1"];
    }

    #[DataProvider('invalidNames')]
    public function testRefusesAnInvalidName(string $name): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A key identifier is 1 to 16 lowercase letters or digits.');

        KeyId::of($name);
    }
}
