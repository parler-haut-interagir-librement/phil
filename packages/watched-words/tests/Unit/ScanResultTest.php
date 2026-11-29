<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Phil\WatchedWords\Action;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Hit;
use Phil\WatchedWords\Outcome;
use Phil\WatchedWords\ScanResult;
use Phil\WatchedWords\Segment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScanResult::class)]
#[UsesClass(Action::class)]
#[UsesClass(Hit::class)]
#[UsesClass(Segment::class)]
#[UsesClass(InvalidInput::class)]
final class ScanResultTest extends TestCase
{
    public function testACleanTextIsPublishedUnchanged(): void
    {
        $result = new ScanResult('all good', []);

        self::assertSame(Outcome::Publish, $result->outcome());
        self::assertTrue($result->isClean());
        self::assertFalse($result->isIncomplete());
        self::assertFalse($result->isFlagged());
        self::assertFalse($result->rewrites());
        self::assertSame([], $result->tags());
        self::assertEquals([new Segment('all good')], $result->segments());
        self::assertSame('all good', $result->rewritten());
        self::assertSame([], new ScanResult('', [])->segments());
    }

    public function testABlockWinsOverEverything(): void
    {
        $result = new ScanResult('x y', [self::hit(Action::Hold, 0, 1), self::hit(Action::Block, 2, 1)], ['slow'], true);

        self::assertSame(Outcome::Block, $result->outcome());
    }

    /**
     * @return iterable<string, array{list<Hit>, list<string>, bool}>
     */
    public static function heldTexts(): iterable
    {
        yield 'a hold entry' => [[self::hit(Action::Hold, 0, 1)], [], false];
        yield 'a regex that gave up' => [[], ['slow'], false];
        yield 'too many hits' => [[], [], true];
    }

    /**
     * @param list<Hit>    $hits
     * @param list<string> $failed
     */
    #[DataProvider('heldTexts')]
    public function testHoldsATextForAModerator(array $hits, array $failed, bool $truncated): void
    {
        $result = new ScanResult('x', $hits, $failed, $truncated);

        self::assertSame(Outcome::Hold, $result->outcome());
        self::assertFalse($result->isClean());
    }

    public function testAnIncompleteScanIsNotClean(): void
    {
        self::assertTrue(new ScanResult('x', [], ['slow'])->isIncomplete());
        self::assertTrue(new ScanResult('x', [], [], true)->isIncomplete());
        self::assertFalse(new ScanResult('x', [], ['slow'])->isClean());
        self::assertFalse(new ScanResult('x', [], [], true)->isClean());
        self::assertFalse(new ScanResult('x', [self::hit(Action::Tag, 0, 1, 't')])->isClean());
    }

    public function testFlagsAndTagsArePublished(): void
    {
        $result = new ScanResult('a b c d', [
            self::hit(Action::Flag, 0, 1),
            self::hit(Action::Tag, 2, 1, 'second'),
            self::hit(Action::Tag, 4, 1, 'first'),
            self::hit(Action::Tag, 6, 1, 'second'),
        ]);

        self::assertSame(Outcome::Publish, $result->outcome());
        self::assertTrue($result->isFlagged());
        self::assertSame(['second', 'first'], $result->tags());
        self::assertFalse($result->rewrites());
        self::assertCount(3, $result->hitsFor(Action::Tag));
        self::assertSame([], $result->hitsFor(Action::Block));
        self::assertSame(['a', 'b'], new ScanResult('a b c', [self::hit(Action::Tag, 0, 1, 'a'), self::hit(Action::Tag, 2, 1, 'a'), self::hit(Action::Tag, 4, 1, 'b')])->tags());
        self::assertSame(['0', '12'], new ScanResult('a b', [self::hit(Action::Tag, 0, 1, '0'), self::hit(Action::Tag, 2, 1, '12')])->tags());
    }

    public function testHitsForKeepsTheirOrderAsAList(): void
    {
        $flag = self::hit(Action::Flag, 2, 1);
        $tag = self::hit(Action::Tag, 0, 1, 't');
        $other = self::hit(Action::Flag, 4, 1);

        self::assertSame([$flag, $other], new ScanResult('a b c', [$tag, $flag, $other])->hitsFor(Action::Flag));
    }

    public function testCensorsReplacesAndLinks(): void
    {
        $text = 'Héllo damn, see FAQ now darn';
        $result = new ScanResult($text, [
            self::hit(Action::Censor, 7, 4, null, 'damn'),
            self::hit(Action::Link, 17, 3, 'https://example.com/faq', 'FAQ'),
            self::hit(Action::Replace, 25, 4, 'oh well', 'darn'),
        ]);

        self::assertTrue($result->rewrites());
        self::assertEquals([
            new Segment('Héllo ■■■■, see '),
            new Segment('FAQ', 'https://example.com/faq'),
            new Segment(' now oh well'),
        ], $result->segments());
        self::assertSame('Héllo **, see FAQ now oh well', new ScanResult($text, [
            self::hit(Action::Censor, 7, 4, null, 'da'),
            self::hit(Action::Link, 17, 3, 'https://example.com/faq', 'FAQ'),
            self::hit(Action::Replace, 25, 4, 'oh well', 'darn'),
        ])->rewritten('*'));
    }

    public function testALinkAtTheEdgesHasNoEmptySegments(): void
    {
        $result = new ScanResult('FAQ', [self::hit(Action::Link, 0, 3, 'https://example.com/', 'FAQ')]);

        self::assertEquals([new Segment('FAQ', 'https://example.com/')], $result->segments());
    }

    public function testACensorMasksEachCharacter(): void
    {
        $result = new ScanResult("ne\u{301}e 👍🏽", [self::hit(Action::Censor, 0, 5, null, "ne\u{301}e"), self::hit(Action::Censor, 6, 8, null, '👍🏽')]);

        self::assertSame('■■■ ■', $result->rewritten());
        self::assertSame('[x][x][x] [x]', $result->rewritten('[x]'));
    }

    public function testOverlappingRewritesKeepTheFirstThenTheLongestThenCensor(): void
    {
        $text = 'abcdefgh';
        $result = new ScanResult($text, [
            self::hit(Action::Replace, 1, 2, 'R', 'bc'),
            self::hit(Action::Link, 0, 2, 'https://example.com/', 'ab'),
            self::hit(Action::Censor, 4, 2, null, 'ef'),
            self::hit(Action::Replace, 4, 2, 'X', 'ef'),
            self::hit(Action::Replace, 4, 3, 'L', 'efg'),
            self::hit(Action::Censor, 7, 1, null, 'h'),
            self::hit(Action::Link, 7, 1, 'https://example.com/', 'h'),
        ]);

        self::assertSame('abcdL■', $result->rewritten());
        self::assertSame('abcdX', new ScanResult('abcdef', [
            self::hit(Action::Link, 4, 2, 'https://example.com/', 'ef'),
            self::hit(Action::Replace, 4, 2, 'X', 'ef'),
        ])->rewritten());
        self::assertSame('abcdY', new ScanResult('abcdef', [
            self::hit(Action::Replace, 4, 2, 'Y', 'ef'),
            self::hit(Action::Replace, 4, 2, 'X', 'ef'),
        ])->rewritten());
    }

    public function testAnOverlapGoesToCensorThenReplaceThenLink(): void
    {
        $link = static fn (): Hit => self::hit(Action::Link, 0, 2, 'https://example.com/', 'ab');
        $replace = static fn (): Hit => self::hit(Action::Replace, 0, 2, 'R', 'ab');
        $censor = static fn (): Hit => self::hit(Action::Censor, 0, 2, null, 'ab');

        self::assertSame('**', new ScanResult('ab', [$link(), $censor()])->rewritten('*'));
        self::assertSame('**', new ScanResult('ab', [$replace(), $censor()])->rewritten('*'));
        self::assertSame('**', new ScanResult('ab', [$link(), $replace(), $censor()])->rewritten('*'));
        self::assertSame('R', new ScanResult('ab', [$link(), $replace()])->rewritten('*'));
        self::assertSame('R', new ScanResult('ab', [$link(), $replace(), $link()])->rewritten('*'));
    }

    public function testAdjacentRewritesBothApply(): void
    {
        $result = new ScanResult('abcd', [self::hit(Action::Replace, 0, 2, '1', 'ab'), self::hit(Action::Replace, 2, 2, '2', 'cd')]);

        self::assertSame('12', $result->rewritten());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMasks(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => ['*****'];
        yield 'invalid UTF-8' => ["\xff"];
    }

    #[DataProvider('invalidMasks')]
    public function testRefusesMasks(string $mask): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A mask holds 1 to 4 characters of UTF-8.');
        new ScanResult('x', [])->segments($mask);
    }

    public function testAcceptsMasksOfUpTo4Characters(): void
    {
        self::assertSame('éééé', new ScanResult('a', [self::hit(Action::Censor, 0, 1, null, 'a')])->rewritten('éééé'));
    }

    private static function hit(Action $action, int $offset, int $length, ?string $argument = null, string $text = 'x'): Hit
    {
        return new Hit('e', $action, $argument, $offset, $length, $text);
    }
}
