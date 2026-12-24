<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Unit\Application;

use Phil\TranslationBundle\Application\ShownSegment;
use Phil\TranslationMemory\Segment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShownSegment::class)]
final class ShownSegmentTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function fields(): iterable
    {
        yield 'as it is' => ['Bonjour.', 'Bonjour.'];
        yield 'a form ends lines with CRLF' => ["a\nb", "a\r\nb"];
        yield 'a textarea drops its first line break' => ["\na", 'a'];
        yield 'a first line break in CRLF' => ["\r\na", 'a'];
        yield 'a first line break in CR' => ["\ra", 'a'];
        yield 'and only the first' => ["\n\na", "\r\na"];
        yield 'no target' => [null, ''];
    }

    #[DataProvider('fields')]
    public function testKnowsTheTargetATextareaGivesBack(?string $target, string $field): void
    {
        $segment = new Segment('k', 'One');
        $shown = ShownSegment::of(null === $target ? $segment : $segment->translate($target));

        self::assertSame($segment->fingerprint->value, $shown->source);
        self::assertTrue($shown->isTarget($field));
        self::assertFalse($shown->isTarget($field.' '));
        self::assertFalse($shown->isTarget("\n".$field));
    }

    public function testANonBreakingSpaceIsAnotherTarget(): void
    {
        self::assertFalse(ShownSegment::of(new Segment('k', 'One')->translate("Un\u{A0}!"))->isTarget('Un !'));
    }
}
