<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\MemoryUnit;
use Phil\TranslationMemory\Segmentation\Granularity;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Application\ExportedMessages;
use Phil\TranslationUi\Application\ImportedMessages;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\MessageFiles;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\TranslationUi\Tests\Unit\Fixture\Files;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use Phil\Ujo\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExportedMessages::class)]
#[CoversClass(ImportedMessages::class)]
#[CoversClass(MessageDocuments::class)]
#[CoversClass(MessageFiles::class)]
final class MessagesTest extends TestCase
{
    private Files $files;

    protected function setUp(): void
    {
        $this->files = new Files();
        $this->files->write('en', 'messages', ['hello' => 'Hello', '404' => 'Not found', 'empty' => '', 'spaced' => ' Name: ']);
        $this->files->write('en', 'messages+intl-icu', ['stars' => '{n, plural, one {# star} other {# stars}}']);
        $this->files->write('en', 'emails', ['hello' => 'Dear friend']);
    }

    public function testEachDomainIsAContent(): void
    {
        $messages = $this->messages(new World());
        self::assertSame(['messages:messages', 'messages:emails'], [...$messages->references()]);

        $document = $messages->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        self::assertSame(['messages', 'en', true], [$document->title(), $document->source->language->value, $document->isPublished]);
        self::assertSame([['stars', '{n, plural, one {# star} other {# stars}}', true], ['hello', 'Hello', false], ['404', 'Not found', false], ['empty', '', false], ['spaced', ' Name: ', false]], $this->blocks($document));
        self::assertSame(['paragraph', 'm'.hash('xxh128', 'stars')], [$document->source->content->blocks[0]->type, $document->source->content->blocks[0]->id]);
        self::assertSame(['hello', 'Dear friend', false], $this->blocks($messages->find('messages:emails'))[0]);
    }

    public function testADomainNobodyNamedIsNotTranslated(): void
    {
        $messages = $this->messages(new World());

        foreach (['messages:validators', 'messages:', 'messages', 'emails', 'page:1'] as $reference) {
            self::assertNull($messages->find($reference), $reference);
            self::assertNull($messages->domain($reference), $reference);
        }

        self::assertSame('emails', $messages->domain('messages:emails'));
    }

    public function testADomainThatCannotBeNamedIsAMistake(): void
    {
        $this->expectException(InvalidDocument::class);
        new MessageDocuments($this->files, new World()->segmenter, 'en', ['my domain']);
    }

    public function testTheMessageOfASegment(): void
    {
        $messages = $this->messages(new World());
        $document = $messages->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        $key = $messages->key('messages', 'stars');

        self::assertSame('m'.hash('xxh128', 'stars').'/text', $key);
        self::assertSame(['id' => 'stars', 'icu' => true], $messages->message($document, $key));
        self::assertSame(['id' => 'hello', 'icu' => false], $messages->message($document, (string) $messages->key('messages', 'hello')));
        self::assertNull($messages->message($document, 'gone/text'));
        self::assertNull($messages->message(new World()->page('Hello'), 'p1/text'));
        self::assertSame(['id' => '', 'icu' => false], MessageDocuments::described(new Block('a', 'paragraph', ['message_id' => 4, 'icu' => 1])));
        self::assertSame(['id' => '', 'icu' => false], MessageDocuments::described(new Block('a', 'paragraph', [])));
    }

    #[DataProvider('unknown')]
    public function testAMessageWithoutSourceHasNoKey(string $domain, string $id): void
    {
        self::assertNull($this->messages(new World())->key($domain, $id));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unknown(): iterable
    {
        yield 'unknown' => ['messages', 'nothing'];
        yield 'without a word' => ['messages', 'empty'];
        yield 'of a domain nobody named' => ['validators', 'hello'];
        yield 'of the other domain' => ['emails', 'stars'];
    }

    public function testTheSourceLanguageIsALocale(): void
    {
        self::assertSame('fr-CA', new MessageDocuments($this->files, new World()->segmenter, 'fr_CA', [])->sourceLanguage()->value);
    }

    public function testTheFilesAreReadOnce(): void
    {
        $world = new World();
        $this->files->write('fr', 'messages', ['hello' => ' Bonjour ', '404' => 'Introuvable', 'empty' => 'x', 'spaced' => ' ', 'gone' => 'Parti']);
        $this->files->write('fr', 'messages+intl-icu', ['stars' => '{n, plural, one {# point} other {# points}}']);

        self::assertEquals(new ImportedMessages(3), $this->importing($world));
        $record = $world->record('messages:messages', 'fr', $this->key('hello'));
        self::assertSame(['Bonjour', SegmentState::Translated, null, null, false], [$record->segment()->target, $record->segment()->state, $record->translatedBy(), $record->reviewedBy(), $record->isMachine()]);
        self::assertSame('2027-03-01 12:00:00.000000', $record->updatedAt()->format('Y-m-d H:i:s.u'));
        self::assertSame('Introuvable', $world->record('messages:messages', 'fr', $this->key('404'))->segment()->target);
        self::assertSame([2, 1], [$world->record('messages:messages', 'fr', $this->key('404'))->position(), $record->position()]);
        self::assertCount(3, $world->store, 'the memory learns them');

        self::assertEquals(new ImportedMessages(0), $this->importing($world), 'a second time, nothing is new');
    }

    public function testWhatAPersonWroteStays(): void
    {
        $world = new World();
        $messages = $this->messages($world);
        $document = $messages->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        $world->suggest($document, 'fr', 'Salut', $this->key('hello'));
        $world->translate($document, 'fr', 'Perdu', $this->key('404'));

        $this->files->write('fr', 'messages', ['hello' => 'Bonjour', '404' => 'Introuvable']);

        self::assertEquals(new ImportedMessages(0, ['hello', '404']), $this->importing($world));
        self::assertSame('Salut', $world->record('messages:messages', 'fr', $this->key('hello'))->segment()->target);
    }

    public function testWhatTheMemoryProposedGivesWay(): void
    {
        $world = new World();
        $world->store->add(new MemoryUnit(LanguageTag::of('en'), LanguageTag::of('fr'), 'Hello', 'Allô'));

        $this->files->write('fr', 'messages', ['hello' => 'Bonjour']);

        self::assertEquals(new ImportedMessages(1), $this->importing($world));
        self::assertSame('Bonjour', $world->record('messages:messages', 'fr', $this->key('hello'))->segment()->target);
    }

    public function testAMessageOfSeveralSentencesIsLeftOut(): void
    {
        $world = new World(Granularity::Sentence);
        $this->files->write('en', 'emails', ['two' => 'Hello. How are you?', 'one' => 'Hello.']);
        $this->files->write('fr', 'emails', ['two' => 'Bonjour. Ça va ?', 'one' => 'Bonjour.']);

        self::assertEquals(new ImportedMessages(1, skipped: 1), $this->importing($world, 'emails'));
    }

    public function testTheTranslationsAreWrittenBesideThoseOfTheFiles(): void
    {
        $world = new World();
        $this->files->write('en', 'messages', ['new' => 'New', 'old' => 'Old', 'spaced' => ' Name: ', 'same' => 'Same', 'proposed' => 'Proposed']);
        $this->files->write('fr', 'messages', ['old' => 'Vieux', 'gone' => 'Parti', 'same' => 'Pareil']);

        $document = $this->messages($world)->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        $world->translate($document, 'fr', 'Neuf', $this->key('new'));
        $world->translate($document, 'fr', 'Nom :', $this->key('spaced'));
        $world->translate($document, 'fr', 'Pareil', $this->key('same'));
        $world->suggest($document, 'fr', 'Proposé', $this->key('proposed'));
        $world->translate($document, 'fr', '{n, plural, one {# point} other {# points}}', $this->key('stars'));

        $exported = $this->exporting($world);
        self::assertSame([3, 2], [$exported->changed, $exported->waiting]);
        self::assertSame('fr', $exported->catalogue->getLocale());
        self::assertSame(['old' => 'Vieux', 'gone' => 'Parti', 'same' => 'Pareil', 'new' => 'Neuf', 'spaced' => ' Nom : '], array_diff_key($exported->catalogue->all('messages'), ['stars' => '']));
        self::assertSame(['stars' => '{n, plural, one {# point} other {# points}}'], $exported->catalogue->all('messages+intl-icu'));

        $world->review($document, 'fr', $this->key('new'));
        $reviewed = $this->exporting($world, true);
        self::assertSame([1, 5], [$reviewed->changed, $reviewed->waiting]);
        self::assertSame(['old' => 'Vieux', 'gone' => 'Parti', 'same' => 'Pareil', 'new' => 'Neuf'], $reviewed->catalogue->all('messages'));
    }

    public function testAMessageWhoseSourceChangedKeepsWhatTheFileSays(): void
    {
        $world = new World();
        $document = $this->messages($world)->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        $world->translate($document, 'fr', 'Bonjour à toi', $this->key('hello'));
        $this->files->write('en', 'messages', ['hello' => 'Hello there']);
        $this->files->write('fr', 'messages', ['hello' => 'Bonjour']);

        $exported = $this->exporting($world);
        self::assertSame([0, 2, ['hello' => 'Bonjour']], [$exported->changed, $exported->waiting, $exported->catalogue->all('messages')]);
    }

    /**
     * Written in half, a message would mix two languages.
     */
    public function testAMessageOfSeveralSentencesWaitsForAll(): void
    {
        $world = new World(Granularity::Sentence);
        $this->files->write('en', 'emails', ['two' => 'Hello. How are you?', 'three' => 'One. Two. Three.']);
        $document = $this->messages($world)->find('messages:emails');
        self::assertInstanceOf(SiteDocument::class, $document);
        $world->prepare($document, 'fr');
        $keys = array_keys($world->translations->records('messages:emails', LanguageTag::of('fr')));
        self::assertCount(5, $keys);
        $world->translate($document, 'fr', 'Ça va ?', $keys[1]);
        $world->translate($document, 'fr', 'Un.', $keys[2]);
        $world->translate($document, 'fr', 'Trois.', $keys[4]);

        $exported = $this->exporting($world, domain: 'emails');
        self::assertSame([0, 2, []], [$exported->changed, $exported->waiting, $exported->catalogue->all('emails')]);

        $world->translate($document, 'fr', 'Bonjour.', $keys[0]);
        self::assertSame(['two' => 'Bonjour. Ça va ?'], $this->exporting($world, domain: 'emails')->catalogue->all('emails'));
    }

    /**
     * The files of `fr_CA` hold what is written for Canada, not what they borrow from `fr`.
     */
    public function testTheMessagesBorrowedFromAnotherLanguageAreNotWritten(): void
    {
        $world = new World();
        $this->files->write('fr', 'messages', ['hello' => 'Bonjour']);
        $this->files->write('fr_CA', 'messages', ['404' => 'Pas trouvé'], 'fr');

        self::assertEquals(new ImportedMessages(1), $this->importing($world, language: 'fr-CA'));
        $exported = $this->exporting($world, language: 'fr-CA');
        self::assertSame(['fr_CA', ['404' => 'Pas trouvé']], [$exported->catalogue->getLocale(), $exported->catalogue->all('messages')]);
    }

    /**
     * @param callable(self, World): mixed $asked
     */
    #[DataProvider('refused')]
    public function testWhatIsNotTranslatedIsRefusedBeforeAnythingIsWritten(callable $asked, string $message): void
    {
        $world = new World();

        try {
            $asked($this, $world);
            self::fail('Nothing was refused.');
        } catch (InvalidDocument $invalidDocument) {
            self::assertSame($message, $invalidDocument->getMessage());
            self::assertSame([], $world->translations->records('messages:messages', LanguageTag::of('en')));
        }
    }

    /**
     * @return iterable<string, array{callable(self, World): mixed, string}>
     */
    public static function refused(): iterable
    {
        $domain = 'The messages of "validators" are not translated here: add the domain to "phil_translation_ui.domains".';
        $language = 'The messages are written in "en": they are not translated into it.';

        yield 'import of another domain' => [static fn (self $test, World $world): ImportedMessages => $test->importing($world, 'validators'), $domain];
        yield 'export of another domain' => [static fn (self $test, World $world): ExportedMessages => $test->exporting($world, domain: 'validators'), $domain];
        yield 'import into the source' => [static fn (self $test, World $world): ImportedMessages => $test->importing($world, language: 'en'), $language];
        yield 'export into the source' => [static fn (self $test, World $world): ExportedMessages => $test->exporting($world, language: 'en'), $language];
    }

    private function messages(World $world): MessageDocuments
    {
        return new MessageDocuments($this->files, $world->segmenter, 'en', ['messages', 'emails']);
    }

    private function files(World $world): MessageFiles
    {
        return new MessageFiles($this->files, $this->messages($world), $world->translations, $world->segments, $world->memory, $world->segmenter, $world->clock);
    }

    private function importing(World $world, string $domain = 'messages', string $language = 'fr'): ImportedMessages
    {
        return $this->files($world)->import($domain, LanguageTag::of($language));
    }

    private function exporting(World $world, bool $onlyReviewed = false, string $domain = 'messages', string $language = 'fr'): ExportedMessages
    {
        return $this->files($world)->export($domain, LanguageTag::of($language), $onlyReviewed);
    }

    private function key(string $id): string
    {
        return 'm'.hash('xxh128', $id).'/text';
    }

    /**
     * @return list<array{mixed, mixed, mixed}>
     */
    private function blocks(?SiteDocument $document): array
    {
        return array_map(static fn (Block $block): array => [$block->data['message_id'] ?? null, $block->data['text'] ?? null, $block->data['icu'] ?? null], $document->source->content->blocks ?? []);
    }

    /**
     * The domain has 255 characters less those before it in the reference of its content.
     */
    public function testTheNameOfADomainFitsInAReference(): void
    {
        $world = new World();
        self::assertNull(new MessageDocuments($this->files, $world->segmenter, 'en', [str_repeat('a', 246)])->find('messages:messages'));

        $this->expectException(InvalidDocument::class);
        new MessageDocuments($this->files, $world->segmenter, 'en', [str_repeat('a', 247)]);
    }

    public function testATranslationOfAMachineBecomesTheOneOfTheFile(): void
    {
        $world = new World();
        $document = $this->messages($world)->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        $world->person->name = null;
        $world->suggest($document, 'fr', 'Allô', self::key('hello'));
        $world->record('messages:messages', 'fr', self::key('hello'))->attribute(null, null, true);
        $this->files->write('fr', 'messages', ['hello' => 'Bonjour']);
        $saved = $world->segments->saved;

        self::assertEquals(new ImportedMessages(1), $this->importing($world));
        self::assertFalse($world->record('messages:messages', 'fr', self::key('hello'))->isMachine());
        // The four texts of the domain made ready, then the one that changed.
        self::assertSame($saved + 5, $world->segments->saved);
    }

    /**
     * The files of both formats keep what they hold, each in its own.
     */
    public function testAnExportKeepsTheMessagesOfEachFormatApart(): void
    {
        $world = new World();
        $icu = '{n, plural, one {# point} other {# points}}';
        $this->files->write('fr', 'messages', ['hello' => 'Bonjour']);
        $this->files->write('fr', 'messages+intl-icu', ['stars' => $icu]);

        $catalogue = $this->files($world)->export('messages', LanguageTag::of('fr'))->catalogue;
        self::assertSame(['stars' => $icu], $catalogue->all('messages+intl-icu'));

        $catalogue->replace([], 'messages+intl-icu');
        self::assertSame(['hello' => 'Bonjour'], $catalogue->all('messages'));
    }

    public function testATranslationIsWrittenBeforeItsReviewUnlessAskedOtherwise(): void
    {
        $world = new World();
        $document = $this->messages($world)->find('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $document);
        $world->translate($document, 'fr', 'Bonjour', self::key('hello'));
        $exported = $this->files($world)->export('messages', LanguageTag::of('fr'));

        // The empty message of the source waits for nobody.
        self::assertSame([1, 3], [$exported->changed, $exported->waiting]);
    }
}
