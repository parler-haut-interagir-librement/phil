<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion;
use Phil\LiveStreamBundle\Domain\Service\SimilarQuestions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SimilarQuestions::class)]
#[CoversClass(InvalidQuestion::class)]
final class SimilarQuestionsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function pairs(): iterable
    {
        yield 'the same words in another order' => ['Peut-on enregistrer cet atelier ?', 'Cet atelier, peut-on l’enregistrer ?', 97];
        // The same words: only reading them tells who presents whom.
        yield 'an order that changes the meaning' => ['Qui présente Léa ?', 'Qui Léa présente ?', 100];
        yield 'accents and case' => ['À QUELLE HEURE ?', 'a quelle heure', 100];
        yield 'compatibility forms' => ['ﬁn du direct', 'fin du direct', 100];
        yield 'different questions' => ['Où est la salle B ?', 'Quand commence le tournoi ?', 33];
        yield 'no word' => ['?!', 'Pourquoi ?', 0];
        yield 'no word on the right' => ['Pourquoi ?', '…', 0];
        yield 'no word on either side' => ['?!', '…', 0];
        yield 'letters of two bytes' => ['αβγ δ', 'αβγ ε', 80];
        yield 'one letter off' => ['abcd', 'abce', 75];
        yield 'a letter matched late' => ['b', 'ab', 67];
        yield 'digits are words' => ['salle 12', 'salle 13', 88];
    }

    #[DataProvider('pairs')]
    public function testTheScore(string $first, string $second, int $score): void
    {
        $similarity = new SimilarQuestions();

        self::assertSame($score, $similarity->score($first, $second));
        self::assertSame($score, $similarity->score($second, $first));
    }

    public function testTheThreshold(): void
    {
        self::assertSame(90, new SimilarQuestions()->threshold);
        self::assertTrue(new SimilarQuestions()->areSimilar('Qui présente Léa ?', 'Qui Léa présente ?'));
        self::assertTrue(new SimilarQuestions(75)->areSimilar('abcd', 'abce'));
        self::assertFalse(new SimilarQuestions(76)->areSimilar('abcd', 'abce'));
        self::assertSame(50, new SimilarQuestions(50)->threshold);
        self::assertSame(100, new SimilarQuestions(100)->threshold);
    }

    #[DataProvider('badThresholds')]
    public function testTheThresholdIsFiftyToAHundred(int $threshold): void
    {
        $this->expectExceptionObject(InvalidQuestion::because('The similarity threshold is 50 to 100.'));

        new SimilarQuestions($threshold);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function badThresholds(): iterable
    {
        yield 'forty-nine' => [49];
        yield 'a hundred and one' => [101];
    }
}
