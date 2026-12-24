<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Closure;
use Phil\Dictionary\Entry;
use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\PartOfSpeech;
use Phil\Dictionary\Sense;
use Phil\Dictionary\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Entry::class)]
#[CoversClass(Sense::class)]
#[CoversClass(Source::class)]
#[CoversClass(InvalidLexicalData::class)]
final class EntryTest extends TestCase
{
    public function testAnEntryKeepsWhatItIsGiven(): void
    {
        $source = new Source('Wiktionnaire', 'CC-BY-SA-4.0', 'https://fr.wiktionary.org/wiki/dé');
        $sense = new Sense('Petit cube à faces numérotées.', PartOfSpeech::Noun, ['Lancer un dé.'], ['cube'], ['jeton']);
        $entry = new Entry('dé', 'fr-CA', [$sense], $source, 'de');

        self::assertSame(['dé', 'fr-CA', [$sense], $source, 'de'], [$entry->headword, $entry->language, $entry->senses, $entry->source, $entry->pronunciation]);
        self::assertSame(['Petit cube à faces numérotées.', PartOfSpeech::Noun, ['Lancer un dé.'], ['cube'], ['jeton']], [$sense->definition, $sense->partOfSpeech, $sense->examples, $sense->synonyms, $sense->antonyms]);
        self::assertSame(['Wiktionnaire', 'CC-BY-SA-4.0', 'https://fr.wiktionary.org/wiki/dé'], [$source->name, $source->license, $source->url]);
    }

    public function testWhatIsLeftOutIsEmpty(): void
    {
        $source = new Source('Glossaire du jeu', 'CC0-1.0');
        $sense = new Sense('Meneur de jeu.');
        $entry = new Entry('MJ', 'fr', [$sense], $source);

        self::assertNull($source->url);
        self::assertSame([null, [], [], []], [$sense->partOfSpeech, $sense->examples, $sense->synonyms, $sense->antonyms]);
        self::assertNull($entry->pronunciation);
        self::assertSame('mj', $entry->comparedHeadword);
        self::assertSame('élan', new Entry(" E\u{0301}LAN ", 'fr', [$sense], $source)->comparedHeadword);
        self::assertSame('HTTP://example.org', new Source('Glossaire', 'MIT', 'HTTP://example.org')->url);
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function invalidData(): iterable
    {
        $source = new Source('Glossaire', 'CC0-1.0');
        $sense = new Sense('Meneur de jeu.');

        yield 'a source without a name' => [static fn (): Source => new Source(' ', 'MIT'), 'A source has a name: the attribution shows it.'];
        yield 'a source without a licence' => [static fn (): Source => new Source('Glossaire', "\t"), 'The source "Glossaire" names the licence of its data.'];
        yield 'a source linking to a script' => [static fn (): Source => new Source('Glossaire', 'MIT', 'javascript:alert(1)'), 'The source "Glossaire" links to an http(s) address; got "javascript:alert(1)".'];
        yield 'a source linking to an address without a host' => [static fn (): Source => new Source('Glossaire', 'MIT', 'https:///wiki'), 'The source "Glossaire" links to an http(s) address; got "https:///wiki".'];
        yield 'a source linking after a text' => [static fn (): Source => new Source('Glossaire', 'MIT', 'x https://example.org'), 'The source "Glossaire" links to an http(s) address; got "x https://example.org".'];
        yield 'a sense without a definition' => [static fn (): Sense => new Sense(' '), 'A sense has a definition.'];
        yield 'a blank example' => [static fn (): Sense => new Sense('Meneur.', examples: ['Le MJ.', ' ']), 'The sense "Meneur." has a blank example.'];
        yield 'a blank synonym' => [static fn (): Sense => new Sense('Meneur.', synonyms: ['']), 'The sense "Meneur." has a blank synonym.'];
        yield 'a blank antonym' => [static fn (): Sense => new Sense('Meneur.', antonyms: ["\n"]), 'The sense "Meneur." has a blank antonym.'];
        yield 'an entry without a headword' => [static fn (): Entry => new Entry(' ', 'fr', [$sense], $source), 'An entry has a headword, written in UTF-8.'];
        yield 'an entry whose headword is not UTF-8' => [static fn (): Entry => new Entry("d\xE9", 'fr', [$sense], $source), 'An entry has a headword, written in UTF-8.'];
        yield 'an entry of an invalid language' => [static fn (): Entry => new Entry('MJ', 'french', [$sense], $source), 'A language is named by a BCP 47 tag, such as "fr" or "fr-CA"; got "french".'];
        yield 'an entry without a sense' => [static fn (): Entry => new Entry('MJ', 'fr', [], $source), 'The entry "MJ" has at least one sense.'];
        yield 'a blank pronunciation' => [static fn (): Entry => new Entry('MJ', 'fr', [$sense], $source, ' '), 'The pronunciation of "MJ" is given or left out, not blank.'];
    }

    /**
     * @param Closure(): mixed $build
     */
    #[DataProvider('invalidData')]
    public function testDataThatCannotBeHeldIsRefused(Closure $build, string $reason): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs($reason);

        $build();
    }
}
