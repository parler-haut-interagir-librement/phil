<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\DictionaryThesaurus;
use Phil\Dictionary\Entry;
use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\InMemoryDictionary;
use Phil\Dictionary\Sense;
use Phil\Dictionary\Source;
use Phil\Dictionary\ThesaurusEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryDictionary::class)]
#[CoversClass(DictionaryThesaurus::class)]
#[CoversClass(ThesaurusEntry::class)]
final class InMemoryDictionaryTest extends TestCase
{
    private Source $source;

    protected function setUp(): void
    {
        $this->source = new Source('Wiktionnaire', 'CC-BY-SA-4.0');
    }

    public function testAWordIsFoundAsComparedNotAsWritten(): void
    {
        $lawyer = $this->entry('Avocat', 'fr', 'Personne qui plaide.');
        $fruit = $this->entry('avocat', 'fr', 'Fruit de l’avocatier.');
        $dictionary = new InMemoryDictionary($lawyer, $fruit, $this->entry('élan', 'fr', 'Grand cerf.'));

        self::assertSame([$lawyer, $fruit], $dictionary->lookUp(' AVOCAT ', 'fr'));
        self::assertSame('élan', $dictionary->lookUp("E\u{0301}LAN", 'FR')[0]->headword);
        self::assertSame([], $dictionary->lookUp('avocate', 'fr'));
        self::assertSame([], $dictionary->lookUp('avocat', 'en'));
        self::assertSame([], $dictionary->lookUp(' ', 'fr'));
        self::assertSame([], new InMemoryDictionary()->lookUp('avocat', 'fr'));
    }

    public function testTheMostPreciseLanguageThatHasTheWordAnswers(): void
    {
        $france = $this->entry('dîner', 'fr', 'Repas du soir.');
        $quebec = $this->entry('dîner', 'fr-CA', 'Repas du midi.');
        $dictionary = new InMemoryDictionary($france, $quebec, $this->entry('char', 'fr-ca', 'Automobile.'));

        self::assertSame([$quebec], $dictionary->lookUp('dîner', 'fr-CA'));
        self::assertSame([$france], $dictionary->lookUp('dîner', 'fr'));
        self::assertSame([$france], $dictionary->lookUp('dîner', 'fr-BE'));
        self::assertSame('Automobile.', $dictionary->lookUp('char', 'FR-ca')[0]->senses[0]->definition);
        self::assertSame([], $dictionary->lookUp('char', 'fr'));
    }

    public function testALookupInAnInvalidLanguageIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);

        new InMemoryDictionary()->lookUp(' ', 'french');
    }

    public function testTheThesaurusOffersTheWordsOfEverySenseOnceWithTheirSource(): void
    {
        $other = new Source('Glossaire', 'CC0-1.0');
        $dictionary = new InMemoryDictionary(
            new Entry('rapide', 'fr', [
                new Sense('Qui va vite.', synonyms: ['vif', 'prompt'], antonyms: ['lent']),
                new Sense('Fait en peu de temps.', synonyms: ['vif', 'bref'], antonyms: ['lent', 'long']),
            ], $this->source),
            new Entry('rapide', 'fr', [new Sense('Partie d’un cours d’eau.')], $this->source),
            new Entry('rapide', 'fr', [new Sense('Train qui ne s’arrête qu’aux grandes gares.', antonyms: ['omnibus'])], $other),
            new Entry('vite', 'fr', [new Sense('Rapidement.', synonyms: ['tôt'])], $other),
        );
        $thesaurus = new DictionaryThesaurus($dictionary);

        $answers = $thesaurus->lookUp('Rapide', 'fr-CA');

        self::assertCount(2, $answers);
        self::assertSame(['rapide', 'fr', ['vif', 'prompt', 'bref'], ['lent', 'long'], $this->source], [$answers[0]->headword, $answers[0]->language, $answers[0]->synonyms, $answers[0]->antonyms, $answers[0]->source]);
        self::assertSame([[], ['omnibus'], $other], [$answers[1]->synonyms, $answers[1]->antonyms, $answers[1]->source]);
        self::assertSame(['tôt'], $thesaurus->lookUp('vite', 'fr')[0]->synonyms);
        self::assertSame([], $thesaurus->lookUp('lent', 'fr'));
    }

    private function entry(string $headword, string $language, string $definition): Entry
    {
        return new Entry($headword, $language, [new Sense($definition)], $this->source);
    }
}
