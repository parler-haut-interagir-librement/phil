<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Console;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\MessageFiles;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Translation\Exception\ExceptionInterface;
use Symfony\Component\Translation\Writer\TranslationWriterInterface;

/**
 * Writes the translations made on the pages into the catalogue files, to be reviewed as code and deployed.
 */
#[AsCommand(name: 'phil:translation-ui:export-messages', description: 'Writes the translations of the pages into the catalogue files')]
final readonly class ExportMessagesCommand
{
    public function __construct(
        private MessageFiles $files,
        private SiteLanguages $languages,
        private TranslationWriterInterface $writer,
        private string $directory,
        private string $sourceLocale,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The domain of the messages')]
        string $domain,
        #[Argument('The language to write, such as "fr"')]
        string $language,
        #[Option('The format of the files, which is the one they already have: "xlf", "yaml", "php"…')]
        string $format = 'xlf',
        #[Option('Leave out the translations no reviewer approved')]
        bool $onlyReviewed = false,
        #[Option('Say what would change, without writing')]
        bool $dryRun = false,
    ): int {
        $target = $this->languages->find($language);

        if (!$target instanceof LanguageTag) {
            $io->error('The site is not translated into this language: see "phil_translation_ui.languages".');

            return Command::INVALID;
        }

        try {
            $exported = $this->files->export($domain, $target, $onlyReviewed);
        } catch (InvalidDocument $invalidDocument) {
            $io->error($invalidDocument->getMessage());

            return Command::INVALID;
        }

        $io->text([
            \sprintf('%d messages differ from the files.', $exported->changed),
            \sprintf('%d messages have no translation to write, and keep what the files say.', $exported->waiting),
        ]);

        if ($dryRun || 0 === $exported->changed) {
            $io->success('Nothing was written.');

            return Command::SUCCESS;
        }

        try {
            $this->writer->write($exported->catalogue, $format, ['path' => $this->directory, 'default_locale' => $this->sourceLocale]);
        } catch (ExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Written in %s. Read the difference before you commit it.', $this->directory));

        return Command::SUCCESS;
    }
}
