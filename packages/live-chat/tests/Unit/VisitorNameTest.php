<?php

declare(strict_types=1);

namespace Phil\LiveChat\Tests\Unit;

use Phil\LiveChat\Exception\InvalidVisitor;
use Phil\LiveChat\VisitorName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(VisitorName::class)]
#[CoversClass(InvalidVisitor::class)]
final class VisitorNameTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function names(): iterable
    {
        yield 'no name' => [null, null];
        yield 'empty' => ['', null];
        yield 'blank' => [" \t\n ", null];
        yield 'controls only' => ["\x00\x1b\u{200B}", null];
        yield 'plain' => ['Ada', 'Ada'];
        yield 'trimmed and collapsed' => ["  Ada \n\t Lovelace  ", 'Ada Lovelace'];
        yield 'a control in the middle' => ["Ada\x00Lovelace", 'Ada Lovelace'];
        yield 'a direction override' => ["Ada\u{202E}Lovelace", 'Ada Lovelace'];
        yield 'a line separator' => ["Ada\u{2028}Lovelace", 'Ada Lovelace'];
        yield 'invalid UTF-8' => ["Ada\xFF", 'Ada?'];
        yield 'accents' => ['Hélène Côté', 'Hélène Côté'];
        yield 'eighty characters' => [str_repeat('é', 80), str_repeat('é', 80)];
    }

    #[DataProvider('names')]
    public function testANameIsCleaned(?string $given, ?string $expected): void
    {
        self::assertSame($expected, VisitorName::normalize($given));
    }

    public function testANameLongerThanEightyCharactersIsRefused(): void
    {
        $this->expectException(InvalidVisitor::class);
        $this->expectExceptionMessageIs('A visitor name holds at most 80 characters.');

        VisitorName::normalize(str_repeat('é', 81));
    }

    public function testTheLengthIsCountedOnceCleaned(): void
    {
        self::assertSame(str_repeat('a', 80), VisitorName::normalize('   '.str_repeat('a', 80)."\x00   "));
    }
}
