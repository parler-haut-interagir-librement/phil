<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Infrastructure\Console;

use Override;
use Phil\LegalNotices\DocumentType;
use Phil\LegalNotices\Exception\InvalidLegalNotice;
use Phil\LegalNotices\LegalDocumentVersion;
use Phil\LegalNotices\LegalNotices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The values the placeholders of a version have today, as the `values` of its configuration: to run, and to paste under
 * the version, before the publisher or a retention period changes. It writes no file.
 */
#[AsCommand(name: 'phil:legal-notices:freeze', description: 'Writes the values a version of a legal document keeps, to paste in its configuration')]
final class FreezeCommand extends Command
{
    public function __construct(
        private readonly LegalNotices $notices,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('document', InputArgument::REQUIRED, 'legal_notice or privacy_policy', null, array_column(DocumentType::cases(), 'value'))
            ->addArgument('number', InputArgument::REQUIRED, 'The number of the version');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $document = $this->argument($input, 'document');
        $number = $this->argument($input, 'number');
        $type = DocumentType::tryFrom($document);

        if (!$type instanceof DocumentType) {
            $io->error(\sprintf('%s is not a document; legal_notice and privacy_policy are.', InvalidLegalNotice::quote($document)));

            return Command::INVALID;
        }

        $version = array_find($this->notices->history($type)->versions, static fn (LegalDocumentVersion $version): bool => (string) $version->number === $number);

        if (!$version instanceof LegalDocumentVersion) {
            $io->error(\sprintf('The %s has no version %s.', $type->value, $number));

            return Command::INVALID;
        }

        try {
            $values = $this->notices->frozen($version)->values;
        } catch (InvalidLegalNotice $invalidLegalNotice) {
            $io->error($invalidLegalNotice->getMessage());

            return Command::FAILURE;
        }

        if ([] === $values) {
            $io->success(\sprintf('Version %d of the %s names no value that may change.', $version->number, $type->value));

            return Command::SUCCESS;
        }

        $output->writeln([\sprintf('# %s, version %d', $type->value, $version->number), ...$this->yaml($values)], OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    private function argument(InputInterface $input, string $name): string
    {
        $value = $input->getArgument($name);

        return \is_string($value) ? $value : '';
    }

    /**
     * Each text as JSON writes it, which YAML reads between double quotes, its `%` doubled: the container would read
     * `%name%` as a parameter.
     *
     * @param array<string, array<string, string>> $values
     *
     * @return list<string>
     */
    private function yaml(array $values): array
    {
        $lines = ['values:'];

        foreach ($values as $locale => $texts) {
            $lines[] = '    '.$locale.':';

            foreach ($texts as $name => $text) {
                $lines[] = '        '.$name.': '.json_encode(str_replace('%', '%%', $text), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            }
        }

        return $lines;
    }
}
