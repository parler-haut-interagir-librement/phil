<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit;

use Phil\DigitalSignage\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    public function testALineIsTrimmedWithItsRunsOfSpaceMadeOne(): void
    {
        self::assertSame('Hall A — main stage', Text::line(" Hall\tA \n\u{00A0}— main\x07stage  ", 20));
        self::assertSame('', Text::line(" \n ", 0));
    }

    public function testALineIsMeasuredInCharactersOnceNormalized(): void
    {
        self::assertSame('éèà', Text::line('éèà', 3));
        self::assertSame('a b', Text::line('a     b', 3));
        self::assertNull(Text::line('éèàç', 3));
    }

    public function testATextThatIsNotUtf8HasNoLine(): void
    {
        self::assertNull(Text::line("Hall \xFF", 20));
    }
}
