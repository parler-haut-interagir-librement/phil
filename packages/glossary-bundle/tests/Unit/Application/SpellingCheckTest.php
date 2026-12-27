<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Application\Terminology\SpellingSuggestion;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpellingCheck::class)]
#[CoversClass(SpellingSuggestion::class)]
final class SpellingCheckTest extends TestCase
{
    private const string DRAFT = '<p class="lead">La BANQ ouvre.</p><blockquote>Chère BANQ,</blockquote><p>Merci, <q>BANQ</q>, et Banq.</p>';

    public function testQuotationsKeepTheSpellingOfTheirSource(): void
    {
        $suggestions = new SpellingCheck()->suggest(self::DRAFT, TermMatcher::correcting(Entries::library()));

        self::assertEquals([
            new SpellingSuggestion(19, 'BANQ', 'BAnQ', 'banq'),
            new SpellingSuggestion(97, 'Banq', 'BAnQ', 'banq'),
        ], $suggestions);
        self::assertSame('BANQ', substr(self::DRAFT, 19, 4));
        self::assertSame(4, $suggestions[0]->length());
    }

    public function testTheAcceptedSuggestionsAreApplied(): void
    {
        $check = new SpellingCheck();
        $suggestions = $check->suggest(self::DRAFT, TermMatcher::correcting(Entries::library()));

        self::assertSame(
            '<p class="lead">La BAnQ ouvre.</p><blockquote>Chère BANQ,</blockquote><p>Merci, <q>BANQ</q>, et BAnQ.</p>',
            $check->apply(self::DRAFT, $suggestions),
        );
        self::assertSame(
            '<p class="lead">La BAnQ ouvre.</p><blockquote>Chère BANQ,</blockquote><p>Merci, <q>BANQ</q>, et Banq.</p>',
            $check->apply(self::DRAFT, [$suggestions[0]]),
        );
    }

    public function testADecomposedSpellingIsCorrected(): void
    {
        $check = new SpellingCheck();
        $matcher = TermMatcher::correcting([GlossaryEntry::create('montreal', 'Montréal', 'A city.', discouraged: ['Ville-Marié'])]);
        $draft = "<p>À Ville-Marie\u{301}, l’e\u{301}te\u{301}.</p>";
        $suggestions = $check->suggest($draft, $matcher);

        self::assertEquals([new SpellingSuggestion(6, "Ville-Marie\u{301}", 'Montréal', 'montreal')], $suggestions);
        self::assertSame("<p>À Montréal, l’e\u{301}te\u{301}.</p>", $check->apply($draft, $suggestions));
    }

    public function testTheReplacementIsEscaped(): void
    {
        $check = new SpellingCheck();
        $matcher = TermMatcher::correcting([GlossaryEntry::create('r-d', 'R&D <lab>', 'Research.', discouraged: ['RnD'])]);

        self::assertSame('Le R&amp;D &lt;lab&gt; "x".', $check->apply('Le RnD "x".', $check->suggest('Le RnD "x".', $matcher)));
    }

    public function testAStaleOrOverlappingSuggestionIsLeftOut(): void
    {
        $check = new SpellingCheck();

        self::assertSame('BANQ x', $check->apply('BANQ x', [new SpellingSuggestion(1, 'BANQ', 'BAnQ', 'banq')]));
        self::assertSame('BANQ x', $check->apply('BANQ x', [new SpellingSuggestion(3, 'Q x y', 'Z', 'z')]));
        self::assertSame('BANQ x', $check->apply('BANQ x', [new SpellingSuggestion(-1, 'B', 'Z', 'z')]));
        self::assertSame('BANQ x', $check->apply('BANQ x', [new SpellingSuggestion(0, '', 'Z', 'z')]));
        // Applied from the end: the proposal at 2 goes first, the one at 0 overlaps it.
        self::assertSame('BAZ', $check->apply('BANQ x', [
            new SpellingSuggestion(0, 'BANQ', 'BAnQ', 'banq'),
            new SpellingSuggestion(2, 'NQ x', 'Z', 'z'),
        ]));
        self::assertSame('ab BAnQ', $check->apply('ab BANQ', [new SpellingSuggestion(3, 'BANQ', 'BAnQ', 'banq')]));
    }

    public function testTheApplicationNamesTheSkippedElements(): void
    {
        $check = new SpellingCheck(skipped: ['EM']);

        self::assertCount(1, $check->suggest('<em>BANQ</em> <q>BANQ</q>', TermMatcher::correcting(Entries::library())));
    }

    public function testNothingIsProposedForALongOrBrokenText(): void
    {
        $matcher = TermMatcher::correcting(Entries::library());

        self::assertSame([], new SpellingCheck(maxLength: 4)->suggest('BANQ ', $matcher));
        self::assertCount(1, new SpellingCheck(maxLength: 4)->suggest('BANQ', $matcher));
        self::assertSame([], new SpellingCheck()->suggest("BANQ \xFF", $matcher));
        self::assertSame([], new SpellingCheck()->suggest('BANQ', TermMatcher::correcting([])));
    }

    public function testTheDefaultLongestText(): void
    {
        $matcher = TermMatcher::correcting(Entries::library());
        $check = new SpellingCheck();

        self::assertCount(1, $check->suggest(str_repeat(' ', 999_996).'BANQ', $matcher));
        self::assertSame([], $check->suggest(str_repeat(' ', 999_997).'BANQ', $matcher));
    }

    public function testASuggestionAtTheStartOfTheTextIsApplied(): void
    {
        self::assertSame('BAnQ x', new SpellingCheck()->apply('BANQ x', [new SpellingSuggestion(0, 'BANQ', 'BAnQ', 'banq')]));
    }

    public function testASuggestionPastAnAppliedOneIsLeftOutEvenWhenItsTextMatches(): void
    {
        self::assertSame('abcdefgh', new SpellingCheck()->apply('abcdefgh', [
            new SpellingSuggestion(4, 'efgh', 'efgh', 'a'),
            new SpellingSuggestion(2, 'cdef', 'XXXX', 'b'),
        ]));
    }

    public function testASuggestionBeforeTheStartOfTheTextIsLeftOut(): void
    {
        self::assertSame('abcdef', new SpellingCheck()->apply('abcdef', [new SpellingSuggestion(-3, 'def', 'XYZ', 'x')]));
    }

    public function testASuggestionLeftOutDoesNotStopTheOthers(): void
    {
        self::assertSame('BAnQ x', new SpellingCheck()->apply('BANQ x', [
            new SpellingSuggestion(50, 'zzz', 'Z', 'z'),
            new SpellingSuggestion(0, 'BANQ', 'BAnQ', 'banq'),
        ]));
    }

    public function testTheReplacementEscapesQuotesAsHtml5Does(): void
    {
        self::assertSame('L&apos;ours &quot;x&quot;', new SpellingCheck()->apply('Lours', [new SpellingSuggestion(0, 'Lours', 'L\'ours "x"', 'bear')]));
    }
}
