<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\Limits;
use Phil\EasyRead\Rule\LongWords;
use Phil\EasyRead\Rule\NumbersAsWords;
use Phil\EasyRead\Rule\ParagraphLength;
use Phil\EasyRead\Rule\PassiveVoice;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Rule\SpecialCharacters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SentenceLength::class)]
#[CoversClass(ParagraphLength::class)]
#[CoversClass(LongWords::class)]
#[CoversClass(PassiveVoice::class)]
#[CoversClass(NumbersAsWords::class)]
#[CoversClass(Capitals::class)]
#[CoversClass(SpecialCharacters::class)]
final class RulesTest extends TestCase
{
    public function testEachRuleHasItsIdentifier(): void
    {
        self::assertSame('sentence-length', new SentenceLength()->id());
        self::assertSame('paragraph-length', new ParagraphLength()->id());
        self::assertSame('long-words', new LongWords()->id());
        self::assertSame('passive-voice', new PassiveVoice()->id());
        self::assertSame('numbers-as-words', new NumbersAsWords()->id());
        self::assertSame('capitals', new Capitals()->id());
        self::assertSame('special-characters', new SpecialCharacters()->id());
    }

    public function testASentenceLongerThanTheLimitIsFound(): void
    {
        $text = $this->words(15).".\n".$this->words(16).".\n\n".$this->words(25).'. '.$this->words(26).'.';
        $rule = new SentenceLength();

        self::assertSame([['sentence-length', 1, 2, 16, 15], ['sentence-length', 2, 1, 25, 15], ['sentence-length', 2, 2, 26, 15]], $this->found($rule, $text, Level::EasyRead));
        self::assertSame([['sentence-length', 2, 2, 26, 25]], $this->found($rule, $text, Level::PlainLanguage));
        self::assertSame([['sentence-length', 1, 1, 15, 14]], $this->found(new SentenceLength(new Limits(30, 14)), $this->words(15).'.', Level::EasyRead));
        self::assertSame('w1 w2 w3 w4 w5 w6 w7 w8 w9 w10 w11 w12 w13 w14 w15 w16.', $this->findings($rule, $this->words(16).'.', Level::EasyRead)[0]->excerpt);
    }

    public function testAParagraphLongerThanTheLimitIsFound(): void
    {
        $rule = new ParagraphLength();
        $text = "First.\nB.\nC.\nD.\nE.\n\nSecond.\nB.\nC.\nD.\nE.\nF.\n\nThird.\nB.\nC.\nD.\nE.\nF.\nG.";

        self::assertSame([['paragraph-length', 2, 0, 6, 5], ['paragraph-length', 3, 0, 7, 5]], $this->found($rule, $text, Level::EasyRead));
        self::assertSame([['paragraph-length', 3, 0, 7, 6]], $this->found($rule, $text, Level::PlainLanguage));
        self::assertSame('Second.', $this->findings($rule, $text, Level::EasyRead)[0]->excerpt);
        self::assertSame([['paragraph-length', 1, 0, 2, 1]], $this->found(new ParagraphLength(new Limits(1, 1)), 'A. B.', Level::PlainLanguage));
    }

    public function testAWordLongerThanTheLimitIsFoundOnce(): void
    {
        $rule = new LongWords();
        $text = "L'administration réglementation documentation.\nRéglementation abcdefghijklmnop porte-monnaie 1234567890123456.";

        self::assertSame(
            [['long-words', 1, 1, 14, 12], ['long-words', 1, 1, 14, 12], ['long-words', 1, 1, 13, 12], ['long-words', 1, 2, 16, 12]],
            $this->found($rule, $text, Level::EasyRead),
        );
        self::assertSame(["L'administration", 'réglementation', 'documentation', 'abcdefghijklmnop'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::EasyRead)));
        self::assertSame([['long-words', 1, 2, 16, 15]], $this->found($rule, $text, Level::PlainLanguage));
    }

    public function testEachPartOfAWordIsMeasuredOnItsOwn(): void
    {
        self::assertSame([], $this->found(new LongWords(), 'abcdefghijkl-abcdefghijkl abcdefghijkl’abcdefghijkl', Level::EasyRead));
        self::assertSame([['long-words', 1, 1, 13, 12]], $this->found(new LongWords(), 'ab-abcdefghijklm', Level::EasyRead));
        self::assertSame([['long-words', 1, 1, 13, 12]], $this->found(new LongWords(), 'abcdefghijklm’ab', Level::EasyRead));
        self::assertSame([['long-words', 1, 1, 13, 12]], $this->found(new LongWords(), 'abcdefghijklm123abc 12345678901234567890', Level::EasyRead));
        self::assertSame([['long-words', 1, 1, 13, 12]], $this->found(new LongWords(), '1234 abcdefghijklm', Level::EasyRead));
        self::assertSame(['Électroménagers'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings(new LongWords(), 'Électroménagers électroménagers ÉLECTROMÉNAGERS', Level::EasyRead)));
        self::assertSame([['long-words', 1, 1, 13, 10]], $this->found(new LongWords(new Limits(20, 10)), 'abcdefghijklm', Level::EasyRead));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function passives(): iterable
    {
        yield 'French' => ['fr', 'La loi est votée. Les lettres sont envoyées par le bureau. La salle sera ouverte. Le prix ne sera pas inclus.', ['est votée', 'sont envoyées', 'sera ouverte', 'sera pas inclus']];
        yield 'French, other endings' => ['fr', 'Il a été pris. Elle fut repeinte. Les droits seront acquis. Le formulaire est rempli.', ['été pris', 'fut repeinte', 'seront acquis', 'est rempli']];
        yield 'French, uppercase' => ['fr', 'ELLE EST VOTÉE.', ['EST VOTÉE']];
        yield 'French, words that only look like one' => ['fr', 'Le bureau est ici. Il est aussi petit. Le repas est gratuit. Elle est jolie. Il est petites.', []];
        yield 'French, a word ending like one' => ['fr', 'Le bureau est icie.', ['est icie']];
        yield 'French, active' => ['fr', 'Le bureau envoie la lettre. Il est grand. Estimé.', []];
        yield 'French, part of a word' => ['fr', 'Lest votée. Il est votéement.', []];
        yield 'English' => ['en', 'The form is sent by the office. It was written. They are not paid. Being asked is fine.', ['is sent', 'was written', 'are not paid', 'Being asked']];
        yield 'English, words that only look like one' => ['en', 'It is open. It is often late. It is even better. It is ten.', []];
        yield 'English, a word ending like one' => ['en', 'It is opened.', ['is opened']];
        yield 'English, active' => ['en', 'The office sends the form. It is big.', []];
        yield 'another language' => ['de', 'Das Formular ist sent. Il est votée.', []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('passives')]
    public function testAVerbThatLooksPassiveIsFound(string $language, string $text, array $expected): void
    {
        $rule = new PassiveVoice();

        self::assertSame($expected, array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::PlainLanguage, $language)));
        self::assertSame($expected, array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::EasyRead, $language)));
    }

    public function testAPassiveIsPlacedInItsSentence(): void
    {
        self::assertSame([['passive-voice', 2, 1, null, null], ['passive-voice', 2, 1, null, null]], $this->found(new PassiveVoice(), "Il part.\n\nIl est vu et il est pris.", Level::PlainLanguage));
    }

    public function testANumberInWordsIsFoundInEasyReadOnly(): void
    {
        $rule = new NumbersAsWords();
        $text = "Venez avec deux amis.\nIl y a vingt-deux places, un livre neuf et une table. TROIS.";

        self::assertSame([['numbers-as-words', 1, 1, null, null], ['numbers-as-words', 1, 2, null, null], ['numbers-as-words', 1, 3, null, null]], $this->found($rule, $text, Level::EasyRead));
        self::assertSame(['deux', 'vingt-deux', 'TROIS'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::EasyRead)));
        self::assertSame([], $this->found($rule, $text, Level::PlainLanguage));
        self::assertSame(['twenty-one', 'three'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, 'One of twenty-one people, three days.', Level::EasyRead, 'en')));
        self::assertSame([], $this->found($rule, 'Zwei drei deux.', Level::EasyRead, 'de'));
        self::assertSame([], $this->found($rule, 'Deuxième, troisièmement.', Level::EasyRead));
    }

    public function testInPlainLanguageOnlyAnAcronymNeverExplainedIsFound(): void
    {
        $rule = new Capitals();
        $text = "The CRA writes. The Canada Revenue Agency (CRA) and the QPP ( Quebec Pension Plan) or TFSA( a plan).\n\nThe CNESST and CNESST again, a A, Éé ÉCOLE.";

        self::assertSame(['CNESST', 'ÉCOLE'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::PlainLanguage)));
        self::assertSame([['capitals', 2, 1, null, null], ['capitals', 2, 1, null, null]], $this->found($rule, $text, Level::PlainLanguage));
        self::assertSame(['CNESST'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, 'The CNESST. XCNESST (the board).', Level::PlainLanguage)));
        self::assertSame(['CNESST'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, 'The CNESST. (CNESSTX).', Level::PlainLanguage)));
        self::assertSame(['XYZ'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, 'CRA (Canada Revenue Agency) and XYZ.', Level::PlainLanguage)));
        self::assertSame([], $this->findings($rule, 'An eCRA and a CRAb, A, É.', Level::PlainLanguage));
    }

    public function testInEasyReadEveryWordInCapitalsIsFoundOnce(): void
    {
        $rule = new Capitals();
        $text = "The Canada Revenue Agency (CRA) writes.\nCRA and TV, STOP.";

        self::assertSame(['CRA', 'TV', 'STOP'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::EasyRead)));
        self::assertSame([['capitals', 1, 1, null, null], ['capitals', 1, 2, null, null], ['capitals', 1, 2, null, null]], $this->found($rule, $text, Level::EasyRead));
    }

    public function testSpecialCharactersAreFoundInEasyReadOnly(): void
    {
        $rule = new SpecialCharacters();
        $text = "Bring a pen; a card & 10 % (or more) [a] {b} § # * … and... more.\nNothing here, really: fine!\n\nA; b; c.";

        self::assertSame(['; & % ( [ { § # * …', '...', ';'], array_map(static fn (Finding $finding): string => $finding->excerpt, $this->findings($rule, $text, Level::EasyRead)));
        self::assertSame([['special-characters', 1, 1, null, null], ['special-characters', 1, 2, null, null], ['special-characters', 2, 1, null, null]], $this->found($rule, $text, Level::EasyRead));
        self::assertSame([], $this->found($rule, $text, Level::PlainLanguage));
    }

    private function words(int $count): string
    {
        return implode(' ', array_map(static fn (int $i): string => 'w'.$i, range(1, $count)));
    }

    /**
     * @return list<Finding>
     */
    private function findings(RuleInterface $rule, string $text, Level $level, string $language = 'fr'): array
    {
        return array_values([...$rule->check(Document::parse($text), $level, $language)]);
    }

    /**
     * @return list<array{string, int, int, ?int, ?int}>
     */
    private function found(RuleInterface $rule, string $text, Level $level, string $language = 'fr'): array
    {
        return array_map(static fn (Finding $finding): array => [$finding->rule, $finding->paragraph, $finding->sentence, $finding->measure, $finding->limit], $this->findings($rule, $text, $level, $language));
    }
}
