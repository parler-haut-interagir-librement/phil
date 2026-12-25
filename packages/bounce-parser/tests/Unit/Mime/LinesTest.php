<?php

declare(strict_types=1);

namespace Phil\BounceParser\Tests\Unit\Mime;

use Phil\BounceParser\Mime\Lines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Lines::class)]
final class LinesTest extends TestCase
{
    public function testLinesAreCutAtLfAndCrlf(): void
    {
        self::assertSame(['a', 'b', '', "c\r", "d\r"], iterator_to_array(Lines::of("a\nb\r\n\nc\r\r\nd\r")));
        self::assertSame(['a', ''], iterator_to_array(Lines::of("a\n")));
        self::assertSame([''], iterator_to_array(Lines::of('')));
    }
}
