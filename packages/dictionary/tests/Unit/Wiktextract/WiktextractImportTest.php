<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit\Wiktextract;

use Phil\Dictionary\DictionaryThesaurus;
use Phil\Dictionary\Entry;
use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\Import\Rejection;
use Phil\Dictionary\PartOfSpeech;
use Phil\Dictionary\Sense;
use Phil\Dictionary\Source;
use Phil\Dictionary\Wiktextract\ImportedEntries;
use Phil\Dictionary\Wiktextract\WiktextractImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(WiktextractImport::class)]
#[CoversClass(ImportedEntries::class)]
final class WiktextractImportTest extends TestCase
{
    /**
     * @param array<string, mixed> $data
     */
    private function line(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)."\n";
    }

    public function testEachEntryCarriesThePageItsTextComesFrom(): void
    {
        $imported = new WiktextractImport('fr', sourceName: 'Wiktionnaire')->read([$this->line([
            'word' => 'avocat',
            'lang_code' => 'fr',
            'pos' => 'noun',
            'sounds' => [['ipa' => "a'vo.ka"], ['audio' => 'Fr-avocat.ogg'], ['ipa' => '\\a.vɔ.ka\\'], ['ipa' => '/a.vɔ.ka/']],
            'senses' => [
                ['glosses' => ['Auxiliaire de justice.'], 'examples' => [['text' => 'Elle a pris un avocat.'], ['text' => ' '], ['ref' => 'sans texte']], 'synonyms' => [['word' => 'défenseur'], ['word' => 'défenseur'], ['word' => '']]],
                ['glosses' => ['Fruit.', 'Fruit de l’avocatier.'], 'antonyms' => [['sense' => 'sans mot']]],
                ['tags' => ['no-gloss']],
                ['glosses' => [' ', 3]],
                'pas un objet',
            ],
        ])]);

        $source = new Source('Wiktionnaire', 'CC-BY-SA-4.0', 'https://fr.wiktionary.org/wiki/avocat');
        self::assertEquals([new Entry('avocat', 'fr', [
            new Sense('Auxiliaire de justice.', PartOfSpeech::Noun, ['Elle a pris un avocat.'], ['défenseur']),
            new Sense('Fruit de l’avocatier.', PartOfSpeech::Noun),
        ], $source, '/a.vɔ.ka/')], $imported->entries);
        self::assertSame([], $imported->rejections);
        self::assertSame('Auxiliaire de justice.', $imported->dictionary()->lookUp('Avocat', 'fr-CA')[0]->senses[0]->definition);
    }

    /**
     * @return iterable<string, array{list<string>, ?string}>
     */
    public static function transcriptions(): iterable
    {
        yield 'the form of the French Wiktionary' => [['\\a.vɔ.ka\\', '[æ̃.ˈn‿a.vo.ka]'], '/a.vɔ.ka/'];
        yield 'one outside the IPA' => [["\\a'vo\\", '[a.vo]'], '[a.vo]'];
        yield 'one left open' => [['\\a.vo', 'a.vo\\'], null];
        yield 'an empty one' => [['\\\\'], null];
        yield 'one that holds a slash' => [['\\a/vo\\'], null];
    }

    /**
     * @param list<string> $transcriptions
     */
    #[DataProvider('transcriptions')]
    public function testTheMainPronunciationIsKeptBetweenSlashes(array $transcriptions, ?string $expected): void
    {
        $imported = $this->import(['word' => 'avocat', 'lang_code' => 'fr', 'sounds' => array_map(static fn (string $ipa): array => ['ipa' => $ipa], $transcriptions), 'senses' => [['glosses' => ['Fruit.']]]]);

        self::assertSame($expected, $imported->entries[0]->pronunciation);
    }

    public function testTheEntriesComeOneAtATime(): void
    {
        $lines = (function (): iterable {
            yield "\n";
            yield $this->line(['word' => 'avocat', 'lang_code' => 'fr', 'senses' => [['glosses' => ['Fruit.']]]]);
            yield $this->line(['word' => 'lawyer', 'lang_code' => 'en', 'senses' => [['glosses' => ['A lawyer.']]]]);
            yield "{\n";
            throw new RuntimeException('Read ahead.');
        })();
        $read = [];

        try {
            foreach (new WiktextractImport('fr', ['fr'])->stream($lines) as $item) {
                $read[] = $item instanceof Rejection ? $item->line : $item->headword;
            }
            self::fail('The lines end on a failure.');
        } catch (RuntimeException) {
            self::assertSame(['avocat', 4], $read);
        }
    }

    public function testAFileIsStreamed(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'wiktextract');
        file_put_contents($file, $this->line(['word' => 'avocat', 'lang_code' => 'fr', 'senses' => [['glosses' => ['Fruit.']]]]));

        try {
            self::assertCount(1, [...new WiktextractImport('fr')->streamFile($file)]);
        } finally {
            unlink($file);
        }
    }

    public function testTheTitleOfThePageIsWrittenAsTheWiktionaryWritesIt(): void
    {
        $imported = new WiktextractImport('en')->read([$this->line(['word' => 'ice cream/1', 'lang_code' => 'en', 'senses' => [['glosses' => ['A frozen dessert.']]]])]);

        self::assertSame('https://en.wiktionary.org/wiki/ice_cream%2F1', $imported->entries[0]->source->url);
        self::assertSame(['Wiktionary', 'CC-BY-SA-4.0'], [$imported->entries[0]->source->name, $imported->entries[0]->source->license]);
        self::assertNull($imported->entries[0]->senses[0]->partOfSpeech);
        self::assertNull($imported->entries[0]->pronunciation);
    }

    public function testThePartsOfSpeechAreMappedWhereUniversalDependenciesHasOneTag(): void
    {
        $lines = [];
        foreach (['name', 'verb', 'adj', 'adv', 'pron', 'det', 'article', 'prep', 'postp', 'intj', 'num', 'conj', 'phrase', 3] as $part) {
            $lines[] = $this->line(['word' => 'mot', 'lang_code' => 'fr', 'pos' => $part, 'senses' => [['glosses' => ['Un sens.']]]]);
        }

        $parts = array_map(static fn (Entry $entry): ?PartOfSpeech => $entry->senses[0]->partOfSpeech, new WiktextractImport('fr')->read($lines)->entries);

        self::assertSame([
            PartOfSpeech::ProperNoun, PartOfSpeech::Verb, PartOfSpeech::Adjective, PartOfSpeech::Adverb, PartOfSpeech::Pronoun,
            PartOfSpeech::Determiner, PartOfSpeech::Determiner, PartOfSpeech::Adposition, PartOfSpeech::Adposition,
            PartOfSpeech::Interjection, PartOfSpeech::Numeral, null, null, null,
        ], $parts);
    }

    public function testTheSynonymsOfTheWholeWordJoinItsFirstSenseForTheThesaurus(): void
    {
        $imported = new WiktextractImport('fr')->read([$this->line([
            'word' => 'grand',
            'lang_code' => 'fr',
            'synonyms' => [['word' => 'haut'], ['word' => 'immense']],
            'antonyms' => [['word' => 'petit']],
            'senses' => [['glosses' => ['De taille élevée.'], 'synonyms' => [['word' => 'haut']], 'examples' => [['text' => 'Un grand arbre.']]], ['glosses' => ['Important.'], 'synonyms' => [['word' => 'notable'], ['word' => 'notable'], ['word' => 'majeur']]]],
        ])]);

        $first = $imported->entries[0]->senses[0];
        self::assertSame([['haut', 'immense'], ['petit'], ['Un grand arbre.']], [$first->synonyms, $first->antonyms, $first->examples]);
        self::assertSame([['notable', 'majeur'], []], [$imported->entries[0]->senses[1]->synonyms, $imported->entries[0]->senses[1]->antonyms]);
        $answers = new DictionaryThesaurus($imported->dictionary())->lookUp('grand', 'fr');
        self::assertSame('https://fr.wiktionary.org/wiki/grand', $answers[0]->source->url);
    }

    public function testTheRelationsOfTheWholeWordJoinThoseOfTheFirstSenseWithGloss(): void
    {
        $imported = $this->import([
            'word' => 'grand',
            'lang_code' => 'fr',
            'synonyms' => [['word' => 'haut'], ['word' => ' '], ['word' => 'haut'], ['word' => 'immense']],
            'antonyms' => [['word' => 'petit'], ['word' => 'nain'], ['word' => 'minuscule']],
            'senses' => [['tags' => ['no-gloss']], ['glosses' => ['De taille élevée.'], 'synonyms' => [['word' => 'élevé']], 'antonyms' => [['word' => 'nain']]]],
        ]);

        $first = $imported->entries[0]->senses[0];
        self::assertSame([['élevé', 'haut', 'immense'], ['nain', 'petit', 'minuscule']], [$first->synonyms, $first->antonyms]);
    }

    public function testASynonymAloneJoinsTheFirstSense(): void
    {
        $imported = $this->import(['word' => 'grand', 'lang_code' => 'fr', 'synonyms' => [['word' => 'haut']], 'senses' => [['glosses' => ['Élevé.']]]]);

        self::assertSame(['haut'], $imported->entries[0]->senses[0]->synonyms);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function import(array $data): ImportedEntries
    {
        return new WiktextractImport('fr')->read([$this->line($data)]);
    }

    public function testAnAntonymAloneAlsoJoinsTheFirstSense(): void
    {
        $imported = new WiktextractImport('fr')->read([$this->line(['word' => 'grand', 'lang_code' => 'fr', 'antonyms' => [['word' => 'petit']], 'senses' => [['glosses' => ['Élevé.']]]])]);

        self::assertSame(['petit'], $imported->entries[0]->senses[0]->antonyms);
    }

    public function testTheLinesThatGiveNoEntryAreSetAsideWithTheirReason(): void
    {
        $imported = new WiktextractImport('fr')->read([
            "{\"word\": \n",
            "\n",
            "[1, 2]\n",
            "\"avocat\"\n",
            $this->line(['word' => 'avocat', 'senses' => [['glosses' => ['Fruit.']]]]),
            $this->line(['word' => 'avocat', 'lang_code' => 'français', 'senses' => [['glosses' => ['Fruit.']]]]),
            $this->line(['word' => 'avocat', 'lang_code' => 'fr', 'senses' => 'aucun']),
            $this->line(['word' => ' ', 'lang_code' => 'fr', 'senses' => [['glosses' => ['Fruit.']]]]),
            $this->line(['word' => 'avocat', 'lang_code' => 'fr', 'senses' => [['glosses' => ['Fruit.']]]]),
        ]);

        self::assertCount(1, $imported->entries);
        self::assertEquals([
            new Rejection(1, '{"word": ', 'The line is not JSON: Syntax error.'),
            new Rejection(3, '[1, 2]', 'The line has a "word" and a "lang_code".'),
            new Rejection(4, '"avocat"', 'The line is not a JSON object.'),
            new Rejection(5, '{"word":"avocat","senses":[{"glosses":["Fruit."]}]}', 'The line has a "word" and a "lang_code".'),
            new Rejection(6, '{"word":"avocat","lang_code":"français","senses":[{"glosses":["Fruit."]}]}', 'A language is named by a BCP 47 tag, such as "fr" or "fr-CA"; got "français".'),
            new Rejection(7, '{"word":"avocat","lang_code":"fr","senses":"aucun"}', 'The entry "avocat" has no sense with a gloss.'),
            new Rejection(8, '{"word":" ","lang_code":"fr","senses":[{"glosses":["Fruit."]}]}', 'An entry has a headword, written in UTF-8.'),
        ], $imported->rejections);
    }

    public function testAJsonDeeperThanAnEntryIsSetAside(): void
    {
        $imported = new WiktextractImport('fr')->read([str_repeat('[', 63).str_repeat(']', 63), str_repeat('[', 64).str_repeat(']', 64)]);

        self::assertSame('The line has a "word" and a "lang_code".', $imported->rejections[0]->reason);
        self::assertSame('The line is not JSON: Maximum stack depth exceeded.', $imported->rejections[1]->reason);
    }

    public function testOnlyTheLanguagesAskedForAreKept(): void
    {
        $lines = [
            $this->line(['word' => 'chat', 'lang_code' => 'fr', 'senses' => [['glosses' => ['Félin.']]]]),
            $this->line(['word' => 'cat', 'lang_code' => 'en', 'senses' => [['glosses' => ['Félin.']]]]),
            $this->line(['word' => 'chat', 'lang_code' => 'fr-CA', 'senses' => [['glosses' => ['Félin.']]]]),
            $this->line(['word' => 'gato', 'lang_code' => 'es', 'senses' => []]),
        ];

        $imported = new WiktextractImport('fr', ['FR', 'fr-CA'])->read($lines);

        self::assertSame(['fr', 'fr-CA'], array_map(static fn (Entry $entry): string => $entry->language, $imported->entries));
        self::assertSame([], $imported->rejections);
        self::assertCount(3, new WiktextractImport('fr')->read($lines)->entries);
    }

    public function testADumpIsReadFromItsFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'wiktextract');
        self::assertIsString($path);
        file_put_contents($path, $this->line(['word' => 'chat', 'lang_code' => 'fr', 'senses' => [['glosses' => ['Félin.']]]]));

        try {
            $imported = new WiktextractImport('fr')->readFile($path);
        } finally {
            unlink($path);
        }

        self::assertSame('chat', $imported->entries[0]->headword);
    }

    public function testAnEditionThatIsNotASubdomainIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('A Wiktionary edition is named by its subdomain, such as "fr"; got "evil.example/".');

        new WiktextractImport('evil.example/');
    }

    #[DoesNotPerformAssertions]
    public function testAnEditionMustBeTheWholeSubdomain(): void
    {
        foreach (['1fr', "fr\n"] as $edition) {
            try {
                new WiktextractImport($edition);
                self::fail($edition);
            } catch (InvalidLexicalData) {
            }
        }
    }

    public function testAnEditionOfARegionalWiktionaryIsTaken(): void
    {
        $imported = new WiktextractImport('zh-min-nan')->read([$this->line(['word' => 'ti', 'lang_code' => 'nan', 'senses' => [['glosses' => ['Tea.']]]])]);

        self::assertSame('https://zh-min-nan.wiktionary.org/wiki/ti', $imported->entries[0]->source->url);
    }

    public function testASourceWithoutLicenceIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('The source "Wiktionary" names the licence of its data.');

        new WiktextractImport('fr', license: ' ');
    }

    public function testALanguageToKeepThatIsNotATagIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);

        new WiktextractImport('fr', ['français']);
    }
}
