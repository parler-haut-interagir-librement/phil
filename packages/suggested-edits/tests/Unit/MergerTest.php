<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use Phil\SuggestedEdits\Merger;
use Phil\SuggestedEdits\SuggestedChange;
use Phil\TextDiff\ChangeKind;
use Phil\TextDiff\Exception\InvalidText;
use Phil\TextDiff\Tokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Merger::class)]
#[CoversClass(SuggestedChange::class)]
final class MergerTest extends TestCase
{
    private const string BASE = 'The quick brown fox jumps over the lazy dog.';

    private const string PROPOSED = 'The quick red fox jumps over the lazy cat.';

    public function testOnAnUnchangedContentEveryChangeAppliesWhereTheAuthorMadeIt(): void
    {
        $changes = new Merger()->changes(self::BASE, self::PROPOSED, self::BASE);

        self::assertEquals([
            new SuggestedChange(0, ChangeKind::Replacement, 'brown', 'red', true, 10, 15, 10, 15),
            new SuggestedChange(1, ChangeKind::Replacement, 'dog', 'cat', true, 40, 43, 40, 43),
        ], $changes);
    }

    public function testAChangeIsPlacedInTheCurrentTextFromTheTokensBothKept(): void
    {
        $changes = new Merger()->changes(self::BASE, self::PROPOSED, 'A quick brown fox leaps over the lazy dog!');

        self::assertEquals([
            new SuggestedChange(0, ChangeKind::Replacement, 'brown', 'red', true, 8, 13, 8, 13),
            new SuggestedChange(1, ChangeKind::Replacement, 'dog', 'cat', true, 38, 41, 38, 41),
        ], $changes);
    }

    public function testAChangeOnATokenTheContentChangedIsStale(): void
    {
        $changes = new Merger()->changes(self::BASE, self::PROPOSED, 'The quick green fox jumps over the lazy dog.');

        self::assertEquals(new SuggestedChange(0, ChangeKind::Replacement, 'brown', 'red', false), $changes[0]);
        self::assertTrue($changes[1]->applicable);
    }

    public function testAChangeTheContentAlreadyMadeTheSameWayIsStale(): void
    {
        $changes = new Merger()->changes(self::BASE, self::PROPOSED, 'The quick red fox jumps over the lazy dog.');

        self::assertFalse($changes[0]->applicable);
        self::assertTrue($changes[1]->applicable);
    }

    public function testTwoReplacementsSideBySideApply(): void
    {
        // "ab" is one token for the suggestion; ".c" are two for the content: adjacent, no token shared.
        $changes = new Merger()->changes('ab.c', 'xy.c', 'ab!c');

        self::assertEquals([new SuggestedChange(0, ChangeKind::Replacement, 'ab', 'xy', true, 0, 2, 0, 2)], $changes);
    }

    public function testAReplacementRightAfterAReplacementOfTheContentApplies(): void
    {
        $changes = new Merger()->changes('ab.c', 'ab!c', 'xy.c');

        self::assertEquals([new SuggestedChange(0, ChangeKind::Replacement, '.', '!', true, 2, 3, 2, 3)], $changes);
    }

    public function testADeletionNextToAReplacementApplies(): void
    {
        $changes = new Merger()->changes('ab.c', '.c', 'ab!c');

        self::assertEquals([new SuggestedChange(0, ChangeKind::Deletion, 'ab', '', true, 0, 2, 0, 2)], $changes);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function touchingAnInsertion(): iterable
    {
        yield 'an insertion of the suggestion right before a change of the content' => ['a.b', 'a!.b', 'a,b'];
        yield 'an insertion of the suggestion right after a change of the content' => ['a.b', 'a.!b', 'a,b'];
        yield 'an insertion of the suggestion right before a deletion of the content' => ['a.b', 'a!.b', 'ab'];
        yield 'an insertion of the suggestion right after a deletion of the content' => ['a.b', 'a.!b', 'ab'];
        yield 'an insertion of the suggestion where the content inserted' => ['a.b', 'a.!b', 'a.?b'];
        yield 'a change of the suggestion right before an insertion of the content' => ['a.b', 'a,b', 'a.?b'];
        yield 'a change of the suggestion right after an insertion of the content' => ['a.b', 'a.c', 'a.?b'];
        yield 'an insertion at the end where the content deleted its last token' => ['a.b', 'a.b!', 'a.'];
    }

    #[DataProvider('touchingAnInsertion')]
    public function testAChangeTouchingAnInsertionIsStale(string $base, string $proposed, string $current): void
    {
        $changes = new Merger()->changes($base, $proposed, $current);

        self::assertCount(1, $changes);
        self::assertFalse($changes[0]->applicable);
        self::assertNull($changes[0]->start);
        self::assertNull($changes[0]->byteEnd);
    }

    public function testAnInsertionAtTheEndIsPlacedAtTheEndOfTheCurrentText(): void
    {
        $changes = new Merger()->changes('one two', 'one two three', 'uno one two');

        self::assertEquals([new SuggestedChange(0, ChangeKind::Insertion, '', ' three', true, 11, 11, 11, 11)], $changes);
    }

    public function testAnInsertionAtTheStartIsPlacedBeforeTheFirstKeptToken(): void
    {
        $changes = new Merger()->changes('one two three', 'zero one two three', 'one two 3');

        self::assertEquals([new SuggestedChange(0, ChangeKind::Insertion, '', 'zero ', true, 0, 0, 0, 0)], $changes);
    }

    public function testAnInsertionIntoAnEmptyText(): void
    {
        self::assertEquals([new SuggestedChange(0, ChangeKind::Insertion, '', 'hello', true, 0, 0, 0, 0)], new Merger()->changes('', 'hello', ''));
    }

    public function testCharactersAndBytesAreCountedApart(): void
    {
        $changes = new Merger()->changes('Été chaud ici', 'Été froid ici', 'Déjà, été chaud ici');

        self::assertEquals([new SuggestedChange(0, ChangeKind::Replacement, 'chaud', 'froid', true, 10, 15, 14, 19)], $changes);
    }

    public function testTheTokenizerOfTheSuggestionIsUsed(): void
    {
        $changes = new Merger()->changes("one\ntwo\nthree", "one\n2\nthree", "zero\none\ntwo\nthree", Tokenizer::Lines);

        self::assertEquals([new SuggestedChange(0, ChangeKind::Replacement, 'two', '2', true, 9, 12, 9, 12)], $changes);
    }

    public function testPastTheEditsSearchedForTheRestIsOneChange(): void
    {
        $changes = new Merger(1)->changes('a b c d', 'w b x d', 'a b c d');

        self::assertCount(1, $changes);
        self::assertSame('a b c', $changes[0]->old);
        self::assertSame('w b x', $changes[0]->new);
    }

    public function testATextThatIsNotUtf8Throws(): void
    {
        $this->expectException(InvalidText::class);

        new Merger()->changes("a\xFF", 'b', 'a');
    }

    public function testChangesOfTheContentBeforeAndAfterAreSkipped(): void
    {
        $base = 'a b c d e f g';
        $changes = new Merger()->changes($base, 'a b X d Y f g', 'A b c d e f G');

        self::assertSame([true, true], array_map(static fn (SuggestedChange $change): bool => $change->applicable, $changes));
        self::assertSame([4, 8], array_map(static fn (SuggestedChange $change): ?int => $change->start, $changes));
    }

    public function testEveryLaterChangeOfTheContentIsLookedAt(): void
    {
        // The content's first change ends before the suggestion's; its second meets it.
        $changes = new Merger()->changes('a b c d e', 'a b c X e', 'A b c d E');

        self::assertTrue($changes[0]->applicable);

        $changes = new Merger()->changes('a b c d e', 'a b X d e', 'A b c Y e');

        self::assertTrue($changes[0]->applicable);

        $changes = new Merger()->changes('a b c d e', 'a b X Y e', 'A b c Z e');

        self::assertFalse($changes[0]->applicable);
    }

    /**
     * @return iterable<string, array{string, string, string, Tokenizer}>
     */
    public static function texts(): iterable
    {
        yield 'words' => [self::BASE, self::PROPOSED, 'A quick brown fox leaps over the lazy dog!', Tokenizer::Words];
        yield 'lines' => ["one\ntwo\nthree\nfour", "one\n2\nthree\n4", "zero\none\ntwo\nthree\nfour\nfive", Tokenizer::Lines];
        yield 'paragraphs' => ["One.\n\nTwo.\n\nThree.", "One.\n\nTwo!\n\nThree.", "Zero.\n\nOne.\n\nTwo.\n\nThree.", Tokenizer::Paragraphs];
        yield 'html' => ['<p>Hello <b>world</b></p>', '<p>Hello <i>world</i>!</p>', '<p>Hi there <b>world</b></p>', Tokenizer::Html];
        yield 'accents' => ['Ça va très bien, merci.', 'Ça va très mal, merci !', 'Oui, ça va très bien, merci.', Tokenizer::Words];
    }

    #[DataProvider('texts')]
    public function testEveryApplicableChangePointsAtTheTextItRemoves(string $base, string $proposed, string $current, Tokenizer $tokenizer): void
    {
        $changes = new Merger()->changes($base, $proposed, $current, $tokenizer);

        self::assertNotSame([], $changes);

        foreach ($changes as $index => $change) {
            self::assertSame($index, $change->index);

            if ($change->applicable) {
                self::assertSame($change->old, substr($current, (int) $change->byteStart, (int) $change->byteEnd - (int) $change->byteStart));
                self::assertSame($change->old, mb_substr($current, (int) $change->start, (int) $change->end - (int) $change->start));
            }
        }
    }
}
