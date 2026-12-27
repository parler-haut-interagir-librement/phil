<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Infrastructure;

use Override;
use Phil\TranslationMemory\Segmentation\Granularity;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\MessageFiles;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\TranslationUi\Infrastructure\Console\ExportMessagesCommand;
use Phil\TranslationUi\Infrastructure\Console\ImportMessagesCommand;
use Phil\TranslationUi\Tests\Unit\Fixture\Files;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Dumper\PhpFileDumper;
use Symfony\Component\Translation\Dumper\XliffFileDumper;
use Symfony\Component\Translation\Writer\TranslationWriter;

#[CoversClass(ExportMessagesCommand::class)]
#[CoversClass(ImportMessagesCommand::class)]
final class CommandsTest extends TestCase
{
    private World $world;

    private Files $files;

    private string $directory;

    protected function setUp(): void
    {
        $this->world = new World(Granularity::Sentence);
        $this->files = new Files();
        $this->files->write('en', 'messages', ['hello' => 'Hello', 'bye' => 'Bye', 'two' => 'One. Two.']);

        $this->directory = sys_get_temp_dir().'/phil-translation-ui-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheTranslationsOfTheFilesAreRead(): void
    {
        $this->files->write('fr', 'messages', ['hello' => 'Bonjour']);
        [$status, $display] = $this->importing();

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('1 translations read from the files.', $display);
        self::assertStringNotContainsString('left alone', $display);
        self::assertStringNotContainsString('left out', $display);
    }

    public function testWhatIsLeftAloneIsNamed(): void
    {
        $this->files->write('en', 'messages', ['<info>hello</info>' => 'Hello', 'two' => 'One. Two.']);
        $this->files->write('fr', 'messages', ['<info>hello</info>' => 'Bonjour', 'two' => 'Un. Deux.']);

        $this->world->translate($this->document(), 'fr', 'Salut', $this->key('<info>hello</info>'));
        [$status, $display] = $this->importing();

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('1 messages are translated otherwise on the pages, and were left alone:', $display);
        self::assertStringContainsString('* <info>hello</info>', $display);
        self::assertStringContainsString('1 messages of several sentences were left out', $display);
    }

    public function testTheTranslationsAreWrittenInTheFormatOfTheFiles(): void
    {
        $this->world->translate($this->document(), 'fr', 'Bonjour', $this->key('hello'));
        [$status, $display] = $this->exporting(['--format' => 'php']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('1 messages differ from the files.', $display);
        self::assertStringContainsString('2 messages have no translation to write, and keep what the files say.', $display);
        self::assertStringContainsString('Read the difference before you commit it.', $display);
        self::assertSame(['hello' => 'Bonjour'], require $this->directory.'/messages.fr.php');

        $this->exporting();
        self::assertStringContainsString('source-language="en"', (string) file_get_contents($this->directory.'/messages.fr.xlf'));
    }

    public function testNothingIsWrittenForWhoOnlyLooksOrWhenNothingChanged(): void
    {
        [$status, $display] = $this->exporting();
        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Nothing was written.', $display);

        $this->world->translate($this->document(), 'fr', 'Bonjour', $this->key('hello'));

        foreach ([['--dry-run' => true], ['--only-reviewed' => true]] as $options) {
            [$status, $display] = $this->exporting($options);
            self::assertSame(Command::SUCCESS, $status);
            self::assertStringContainsString('Nothing was written.', $display);
        }

        self::assertDirectoryDoesNotExist($this->directory);
    }

    public function testAFormatThatDoesNotExist(): void
    {
        $this->world->translate($this->document(), 'fr', 'Bonjour', $this->key('hello'));
        [$status, $display] = $this->exporting(['--format' => 'docx']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('docx', $display);
        self::assertStringNotContainsString('Written in', $display);
    }

    public function testALanguageOrADomainThatIsNotTranslated(): void
    {
        foreach ([$this->importing(...), $this->exporting(...)] as $run) {
            [$status, $display] = $run(['language' => 'it']);
            self::assertSame(Command::INVALID, $status);
            self::assertStringContainsString('The site is not translated into this language: see "phil_translation_ui.languages".', $display);

            [$status, $display] = $run(['domain' => 'validators']);
            self::assertSame(Command::INVALID, $status);
            self::assertStringContainsString('add the domain to "phil_translation_ui.domains"', $display);

            [$status, $display] = $run(['language' => 'en']);
            self::assertSame(Command::INVALID, $status);
            self::assertStringContainsString('they are not translated into it', $display);
        }
    }

    /**
     * @param array<string, string|bool> $input
     *
     * @return array{int, string}
     */
    private function importing(array $input = []): array
    {
        return $this->ran(new Command('import', new ImportMessagesCommand($this->files(), new SiteLanguages(['fr', 'en']))), $input);
    }

    /**
     * @param array<string, string|bool> $input
     *
     * @return array{int, string}
     */
    private function exporting(array $input = []): array
    {
        $writer = new TranslationWriter();
        $writer->addDumper('php', new PhpFileDumper());
        $writer->addDumper('xlf', new XliffFileDumper());

        return $this->ran(new Command('export', new ExportMessagesCommand($this->files(), new SiteLanguages(['fr', 'en']), $writer, $this->directory, 'en')), $input);
    }

    /**
     * @param array<string, string|bool> $input
     *
     * @return array{int, string}
     */
    private function ran(Command $command, array $input): array
    {
        $tester = new CommandTester($command);
        $status = $tester->execute([...['domain' => 'messages', 'language' => 'fr'], ...$input]);

        return [$status, (string) preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    private function documents(): MessageDocuments
    {
        return new MessageDocuments($this->files, $this->world->segmenter, 'en', ['messages']);
    }

    private function files(): MessageFiles
    {
        return new MessageFiles($this->files, $this->documents(), $this->world->translations, $this->world->segments, $this->world->memory, $this->world->segmenter, $this->world->clock);
    }

    private function document(): SiteDocument
    {
        return $this->documents()->find('messages:messages') ?? self::fail('The messages are not a content.');
    }

    private function key(string $id): string
    {
        return $this->documents()->key('messages', $id) ?? self::fail('No such message.');
    }
}
