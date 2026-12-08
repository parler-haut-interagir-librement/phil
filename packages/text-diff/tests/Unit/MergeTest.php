<?php

declare(strict_types=1);

namespace Phil\TextDiff\Tests\Unit;

use Phil\TextDiff\Exception\TextDiffException;
use Phil\TextDiff\Exception\UnresolvedConflict;
use Phil\TextDiff\Merge;
use Phil\TextDiff\MergeChunk;
use Phil\TextDiff\MergeChunkKind;
use Phil\TextDiff\Merger;
use Phil\TextDiff\Myers;
use Phil\TextDiff\TextDiff;
use Phil\TextDiff\Tokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TextDiff::class)]
#[CoversClass(Merge::class)]
#[CoversClass(MergeChunk::class)]
#[CoversClass(Merger::class)]
#[CoversClass(UnresolvedConflict::class)]
final class MergeTest extends TestCase
{
    /**
     * Chunks written short: `=` unchanged, `<` ours, `>` theirs, `2` both, `!` conflict, then base|ours|theirs.
     *
     * @return iterable<string, array{string, string, string, list<string>}>
     */
    public static function merges(): iterable
    {
        yield 'nothing changed' => ['a b', 'a b', 'a b', ['=a b|a b|a b']];
        yield 'only ours changed' => ['a b c', 'a x c', 'a b c', ['=a |a |a ', '<b|x|b', '= c| c| c']];
        yield 'only theirs changed' => ['a b c', 'a b c', 'a b y', ['=a b |a b |a b ', '>c|c|y']];
        yield 'each side changed its own word' => ['a b c', 'x b c', 'a b y', ['<a|x|a', '= b | b | b ', '>c|c|y']];
        yield 'the same change on both sides' => ['a b c', 'a x c', 'a x c', ['=a |a |a ', '2b|x|x', '= c| c| c']];
        yield 'two changes of one word' => ['a b c', 'a x c', 'a y c', ['=a |a |a ', '!b|x|y', '= c| c| c']];
        yield 'two insertions at one place' => ['a c', 'a b c', 'a x c', ['=a |a |a ', '!|b |x ', '=c|c|c']];
        yield 'an insertion and a deletion apart' => ['a b c', 'a b c d', 'b c', ['>a |a |', '=b c|b c|b c', '<| d|']];
        yield 'deleted on one side, changed on the other' => ['a b c', 'a c', 'a x c', ['=a |a |a ', '!b ||x ', '=c|c|c']];
        yield 'empty base' => ['', 'a', 'b', ['!|a|b']];
        yield 'everything deleted on both sides' => ['a', '', '', ['2a||']];
        yield 'all empty' => ['', '', '', []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('merges')]
    public function testMergesStretchByStretch(string $base, string $ours, string $theirs, array $expected): void
    {
        self::assertSame($expected, $this->describe(new TextDiff()->merge($base, $ours, $theirs)));
    }

    public function testMergesByLinesLikeDiff3(): void
    {
        $merge = new TextDiff()->merge("one\ntwo\nthree\n", "one\n2\nthree\n", "one\ntwo\nthree\nfour\n", Tokenizer::Lines);

        self::assertSame(Tokenizer::Lines, $merge->tokenizer);
        self::assertTrue($merge->isClean());
        self::assertSame("one\n2\nthree\nfour\n", $merge->text());
        self::assertSame(Tokenizer::Words, new TextDiff()->merge('a', 'a', 'a')->tokenizer);
    }

    public function testACleanMergeGivesItsText(): void
    {
        $merge = new TextDiff()->merge('The quick brown fox.', 'The slow brown fox.', 'The quick brown dog.');

        self::assertTrue($merge->isClean());
        self::assertSame([], $merge->conflicts());
        self::assertSame('The slow brown dog.', $merge->text());
        self::assertSame('The slow brown dog.', $merge->resolve(static fn (): string => '?'));
    }

    public function testConflictsKeepTheBaseAndBothProposals(): void
    {
        $merge = new TextDiff()->merge('The quick brown fox.', 'The slow brown dog.', 'The quick red cat.');

        self::assertFalse($merge->isClean());
        self::assertSame(
            [MergeChunkKind::Conflict],
            array_map(static fn (MergeChunk $chunk): MergeChunkKind => $chunk->kind, $merge->conflicts()),
        );
        self::assertSame(['fox', 'dog', 'cat'], [$merge->conflicts()[0]->base, $merge->conflicts()[0]->ours, $merge->conflicts()[0]->theirs]);
        self::assertSame(
            'The slow red [dog|cat].',
            $merge->resolve(static fn (MergeChunk $conflict): string => '['.$conflict->ours.'|'.$conflict->theirs.']'),
        );
    }

    public function testAConflictIsListedOnceAmongCleanChunks(): void
    {
        $merge = new TextDiff()->merge('a b c d', 'x b y d', 'a b z d');

        self::assertCount(1, $merge->conflicts());
        self::assertSame('y', $merge->conflicts()[0]->ours);
        self::assertSame('x b [y/z] d', $merge->resolve(static fn (MergeChunk $conflict): string => '['.$conflict->ours.'/'.$conflict->theirs.']'));
    }

    public function testTheTextOfAMergeWithConflictsCannotBeRead(): void
    {
        $merge = new TextDiff()->merge('a b c', 'x b y', 'z b w');

        try {
            $merge->text();
            self::fail('The text of a merge with conflicts was read.');
        } catch (UnresolvedConflict $unresolvedConflict) {
            self::assertInstanceOf(TextDiffException::class, $unresolvedConflict);
            self::assertSame('The merge has 2 conflict(s): resolve them, or read its chunks.', $unresolvedConflict->getMessage());
        }
    }

    public function testTheBoundOfEditsMakesConflictsWiderNeverWrong(): void
    {
        self::assertSame('x z y', new TextDiff()->merge('a b c', 'x b y', 'a z c')->text());
        self::assertSame(['!a b c|x b y|a z c'], $this->describe(new TextDiff(0)->merge('a b c', 'x b y', 'a z c')));
    }

    public function testEachChunkSaysWhatItKeeps(): void
    {
        self::assertSame('b', new MergeChunk(MergeChunkKind::Unchanged, 'b', 'o', 't')->merged());
        self::assertSame('o', new MergeChunk(MergeChunkKind::Ours, 'b', 'o', 't')->merged());
        self::assertSame('o', new MergeChunk(MergeChunkKind::Both, 'b', 'o', 't')->merged());
        self::assertSame('t', new MergeChunk(MergeChunkKind::Theirs, 'b', 'o', 't')->merged());
        self::assertNull(new MergeChunk(MergeChunkKind::Conflict, 'b', 'o', 't')->merged());
    }

    /**
     * Every triple of short lists: the chunks give the three lists back, and a side alone, or both sides alike, merge
     * cleanly into that side.
     */
    public function testEveryMergeGivesTheThreeTextsBack(): void
    {
        $lists = $this->lists('ab', 3);
        $merger = new Merger(new Myers(1000));

        foreach ($lists as $base) {
            foreach ($lists as $ours) {
                foreach ($lists as $theirs) {
                    $chunks = $merger->merge($base, $ours, $theirs);
                    $label = implode('', $base).' / '.implode('', $ours).' / '.implode('', $theirs);
                    $merge = new Merge($chunks, Tokenizer::Words);

                    self::assertSame(implode('', $base), implode('', array_map(static fn (MergeChunk $chunk): string => $chunk->base, $chunks)), $label);
                    self::assertSame(implode('', $ours), implode('', array_map(static fn (MergeChunk $chunk): string => $chunk->ours, $chunks)), $label);
                    self::assertSame(implode('', $theirs), implode('', array_map(static fn (MergeChunk $chunk): string => $chunk->theirs, $chunks)), $label);

                    foreach ($chunks as $chunk) {
                        self::assertTrue('' !== $chunk->base || '' !== $chunk->ours || '' !== $chunk->theirs, $label);
                    }

                    if ($ours === $base || $ours === $theirs) {
                        self::assertSame(implode('', $theirs), $merge->text(), $label);
                    } elseif ($theirs === $base) {
                        self::assertSame(implode('', $ours), $merge->text(), $label);
                    }
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function describe(Merge $merge): array
    {
        return array_map(static fn (MergeChunk $chunk): string => match ($chunk->kind) {
            MergeChunkKind::Unchanged => '=',
            MergeChunkKind::Ours => '<',
            MergeChunkKind::Theirs => '>',
            MergeChunkKind::Both => '2',
            MergeChunkKind::Conflict => '!',
        }.$chunk->base.'|'.$chunk->ours.'|'.$chunk->theirs, $merge->chunks);
    }

    /**
     * Every list of at most `$length` tokens of `$alphabet`.
     *
     * @return list<list<string>>
     */
    private function lists(string $alphabet, int $length): array
    {
        $lists = [[]];
        $last = [[]];

        for ($size = 1; $size <= $length; ++$size) {
            $next = [];

            foreach ($last as $list) {
                foreach (str_split($alphabet) as $token) {
                    $next[] = [...$list, $token];
                }
            }

            array_push($lists, ...$next);
            $last = $next;
        }

        return $lists;
    }
}
