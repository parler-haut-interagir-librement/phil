<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\ProjectLexicon;
use Phil\Dictionary\SpellCheck;
use Phil\Dictionary\Suggestions;
use Phil\Dictionary\WordListSpeller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpellCheck::class)]
#[CoversClass(Suggestions::class)]
#[CoversClass(ProjectLexicon::class)]
final class SpellCheckTest extends TestCase
{
    private WordListSpeller $speller;

    protected function setUp(): void
    {
        $this->speller = new WordListSpeller(['fr' => ['mélodie' => 40, 'parodie' => 10, 'dragon' => 30, 'drageon' => 1, 'dragons' => 8, 'aragon' => 2, 'dragées' => 3, 'dagon' => 2, 'darton' => 1, 'jargon' => 4]]);
    }

    public function testAKnownWordIsKeptWithoutCorrections(): void
    {
        $suggestions = new SpellCheck($this->speller)->check('Dragon', 'fr');

        self::assertSame(['Dragon', true, []], [$suggestions->typed, $suggestions->isKnown, $suggestions->candidates]);
    }

    public function testAnUnknownWordIsKeptWithTheCorrectionsBesideIt(): void
    {
        $suggestions = new SpellCheck($this->speller, limit: 3)->check('dargon', 'fr-CA');

        self::assertSame(['dargon', false, ['dragon', 'jargon', 'dagon']], [$suggestions->typed, $suggestions->isKnown, $suggestions->candidates]);
        self::assertSame('dargon', $suggestions->choose());
        self::assertSame('jargon', $suggestions->choose('jargon'));
        self::assertCount(5, new SpellCheck($this->speller)->check('dargon', 'fr')->candidates);
        self::assertCount(1, new SpellCheck($this->speller, limit: 1)->check('dargon', 'fr')->candidates);
    }

    public function testANameOfTheProjectStaysAsTypedThoughACommonWordIsOneLetterAway(): void
    {
        $lexicon = new ProjectLexicon('Élodie', 'Drakkar');
        $check = new SpellCheck($this->speller, $lexicon);

        self::assertSame([true, []], [$check->check('Élodie', 'fr')->isKnown, $check->check('Élodie', 'fr')->candidates]);
        self::assertTrue($check->check('ÉLODIE', 'fr')->isKnown);
        self::assertSame('Élodie', $check->check('Élodie', 'fr')->choose());
        self::assertFalse(new SpellCheck($this->speller)->check('Élodie', 'fr')->isKnown);
        self::assertSame(['mélodie'], new SpellCheck($this->speller)->check('Élodie', 'fr')->candidates);
    }

    public function testTheLexiconGrowsAndKeepsEachWordAsFirstGiven(): void
    {
        $lexicon = new ProjectLexicon('Élodie', 'ÉLODIE', 'Drakkar');
        $grown = $lexicon->with('Valombre', 'drakkar');

        self::assertSame(['Élodie', 'Drakkar'], $lexicon->words());
        self::assertSame(['Élodie', 'Drakkar', 'Valombre'], $grown->words());
        self::assertFalse($lexicon->contains('Valombre'));
        self::assertTrue($grown->contains(' valombre '));
        self::assertFalse($grown->contains(' '));
        self::assertSame([], new ProjectLexicon()->words());
    }

    public function testALexiconOfABlankWordIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('A project lexicon holds words, written in UTF-8.');

        new ProjectLexicon('Élodie', ' ');
    }

    public function testAChoiceOutsideTheCorrectionsIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('"dragée" is not one of the corrections offered for "dargon".');

        new Suggestions('dargon', false, ['dragon'])->choose('dragée');
    }

    public function testNoCorrectionsAtAllIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('At least one correction is proposed; got 0.');

        new SpellCheck($this->speller, limit: 0);
    }
}
