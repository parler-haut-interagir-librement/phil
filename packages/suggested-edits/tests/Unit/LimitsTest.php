<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use Phil\SuggestedEdits\Exception\InvalidSuggestion;
use Phil\SuggestedEdits\Limits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Limits::class)]
#[CoversClass(InvalidSuggestion::class)]
final class LimitsTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $limits = new Limits();

        self::assertSame(65536, $limits->textBytes);
        self::assertSame(20, $limits->pendingPerTarget);
        self::assertSame(50, $limits->pendingPerAuthor);
        self::assertSame(1000, $limits->edits);
    }

    public function testOneIsTheSmallestBound(): void
    {
        $limits = new Limits(1, 1, 1, 1);

        self::assertSame([1, 1, 1, 1], [$limits->textBytes, $limits->pendingPerTarget, $limits->pendingPerAuthor, $limits->edits]);
    }

    /**
     * @return iterable<string, array{int, int, int, int, string}>
     */
    public static function refused(): iterable
    {
        yield 'text' => [0, 1, 1, 1, 'The bound of the text size must be positive; got 0.'];
        yield 'target' => [1, 0, 1, 1, 'The bound of the suggestions waiting for a target must be positive; got 0.'];
        yield 'author' => [1, 1, -1, 1, 'The bound of the suggestions waiting from a member must be positive; got -1.'];
        yield 'edits' => [1, 1, 1, 0, 'The bound of the edits searched for must be positive; got 0.'];
    }

    #[DataProvider('refused')]
    public function testABoundBelowOneThrows(int $text, int $target, int $author, int $edits, string $message): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Limits($text, $target, $author, $edits);
    }
}
