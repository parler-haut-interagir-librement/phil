<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\WordListSpeller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(WordListSpeller::class)]
#[CoversClass(InvalidLexicalData::class)]
final class WordListSpellerTest extends TestCase
{
    public function testAListedWordIsKnownAsCompared(): void
    {
        $speller = new WordListSpeller(['fr' => ['Épée' => 5, '1000' => 1], 'fr-CA' => ['tuque' => 3]]);

        self::assertTrue($speller->isKnown(' ÉPÉE ', 'fr'));
        self::assertTrue($speller->isKnown('1000', 'fr'));
        self::assertSame(['1000'], $speller->candidates('100', 'fr', 5));
        self::assertTrue($speller->isKnown('tuque', 'FR-ca'));
        self::assertFalse($speller->isKnown('tuque', 'fr'));
        self::assertFalse($speller->isKnown('épée', 'fr-CA'), 'The fr-CA list answers alone for fr-CA.');
        self::assertTrue($speller->isKnown('épée', 'fr-BE'));
        self::assertFalse($speller->isKnown('épée', 'en'));
        self::assertFalse($speller->isKnown(' ', 'fr'));
    }

    public function testTheNearestCandidatesComeFirstThenTheMostFrequentThenInAlphabeticalOrder(): void
    {
        $speller = new WordListSpeller(['fr' => [
            'chat' => 50,
            'chas' => 1,
            'chant' => 20,
            'chats' => 20,
            'char' => 50,
            'achat' => 5,
            'chalet' => 60,
            'cheval' => 90,
            'Chaz' => 1,
        ]]);

        self::assertSame(['char', 'chat', 'chas', 'Chaz', 'chant', 'chats', 'achat'], $speller->candidates('cha', 'fr', 10));
        self::assertSame(['char', 'chat'], $speller->candidates('cha', 'fr', 2));
        self::assertSame(['char'], $speller->candidates('cha', 'fr', 1));
        self::assertSame(['char', 'chant', 'chats', 'achat', 'chas', 'Chaz', 'chalet'], $speller->candidates('CHAT', 'fr', 10), 'The typed word itself is never a candidate.');
        self::assertSame([], $speller->candidates('chat', 'en', 10));
        self::assertSame([], $speller->candidates(' ', 'fr', 10));
        self::assertSame([], $speller->candidates('xylophone', 'fr', 10));
    }

    public function testAWordLongerThanAnyWordHasNoCandidate(): void
    {
        $speller = new WordListSpeller(['fr' => [str_repeat('é', 64) => 1]]);

        self::assertSame([str_repeat('é', 64)], $speller->candidates(str_repeat('é', 63).'a', 'fr', 1));
        self::assertSame([], $speller->candidates(str_repeat('é', 64).'a', 'fr', 1));
    }

    public function testAskingForNoCandidateIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('At least one candidate is asked for; got 0.');

        new WordListSpeller([])->candidates('chat', 'fr', 0);
    }

    /**
     * @return iterable<string, array{array<string, array<string, int>>, string}>
     */
    public static function invalidLists(): iterable
    {
        yield 'an invalid language' => [['french' => ['chat' => 1]], 'A language is named by a BCP 47 tag, such as "fr" or "fr-CA"; got "french".'];
        yield 'a blank word' => [['fr' => ['chat' => 1, ' ' => 1]], 'The word list of "fr" holds a blank word or one that is not UTF-8.'];
        yield 'a word that is not UTF-8' => [['fr' => ["\xE9t\xE9" => 1]], 'The word list of "fr" holds a blank word or one that is not UTF-8.'];
        yield 'a negative frequency' => [['fr' => ['chat' => 0, 'chien' => -1]], 'The frequency of "chien" is not negative; got -1.'];
    }

    /**
     * @param array<string, array<string, int>> $frequencies
     */
    #[DataProvider('invalidLists')]
    public function testAWordListThatCannotBeHeldIsRefused(array $frequencies, string $reason): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs($reason);

        new WordListSpeller($frequencies);
    }
}
