<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Domain;

use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidKey;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InfoKey::class)]
#[CoversClass(InvalidKey::class)]
final class InfoKeyTest extends TestCase
{
    public function testItKeepsAValidKey(): void
    {
        self::assertSame('a', InfoKey::of('a')->value);
        self::assertSame('9-salon-2026', InfoKey::of('9-salon-2026')->value);
        self::assertSame(str_repeat('a', 64), InfoKey::of(str_repeat('a', 64))->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'upper case' => ['Salon'];
        yield 'a leading dash' => ['-salon'];
        yield 'an underscore' => ['salon_2026'];
        yield 'a trailing line break' => ["salon\n"];
        yield 'a colon' => ['salon:2026'];
    }

    #[DataProvider('invalidKeys')]
    public function testItRefusesAnInvalidKey(string $key): void
    {
        $this->expectException(InvalidKey::class);
        $this->expectExceptionMessageIsOrContains('is not 1 to 64 lower-case letters, digits or "-"');

        InfoKey::of($key);
    }

    public function testTheMessageCutsALongKey(): void
    {
        try {
            InfoKey::of('É'.str_repeat('é', 99));
            self::fail('The key is refused.');
        } catch (InvalidKey $invalidKey) {
            self::assertStringContainsString('"É'.str_repeat('é', 79).'"', $invalidKey->getMessage());
        }
    }
}
