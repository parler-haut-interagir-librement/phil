<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Console;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\MessageFiles;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reads the translations the catalogue files already have, so that the pages do not ask for them again.
 */
#[AsCommand(name: 'phil:translation-ui:import-messages', description: 'Reads the translations of the catalogue files into the translation pages')]
final readonly class ImportMessagesCommand
{
    public function __construct(
        private MessageFiles $files,
        private SiteLanguages $languages,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The domain of the messages')]
        string $domain,
        #[Argument('The language to read, such as "fr"')]
        string $language,
    ): int {
        $target = $this->languages->find($language);

        if (!$target instanceof LanguageTag) {
            $io->error('The site is not translated into this language: see "phil_translation_ui.languages".');

            return Command::INVALID;
        }

        try {
            $imported = $this->files->import($domain, $target);
        } catch (InvalidDocument $invalidDocument) {
            $io->error($invalidDocument->getMessage());

            return Command::INVALID;
        }

        $io->success(\sprintf('%d translations read from the files.', $imported->imported));

        if ([] !== $imported->differing) {
            $io->warning(\sprintf('%d messages are translated otherwise on the pages, and were left alone:', \count($imported->differing)));
            $io->listing(array_map(OutputFormatter::escape(...), $imported->differing));
        }

        if ($imported->skipped > 0) {
            $io->note(\sprintf('%d messages of several sentences were left out: translate them on the pages, or set the granularity of phil/translation-bundle to "block".', $imported->skipped));
        }

        return Command::SUCCESS;
    }
}
