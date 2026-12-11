<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Console;

use Override;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\AssessmentBundle\Application\BankAdministration;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Imports a document of the exchange format: each question and stimulus saved as a new version when it differs, each
 * assessment replaced.
 */
#[AsCommand(name: 'phil:assessment:import', description: 'Imports a document of the exchange format phil-assessment/1')]
final class ImportDocumentCommand extends Command
{
    public function __construct(
        private readonly BankAdministration $administration,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'The JSON document');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $input->getArgument('file');
        $json = \is_string($file) && is_file($file) ? file_get_contents($file) : false;

        if (false === $json) {
            $output->writeln('<error>The file cannot be read.</error>');

            return Command::FAILURE;
        }

        try {
            $report = $this->administration->importDocument($json);
        } catch (InvalidDocument $invalidDocument) {
            $output->writeln(\sprintf('<error>%s</error>', $invalidDocument->getMessage()));

            return Command::FAILURE;
        }

        foreach ($report['questions'] as $id => $version) {
            $output->writeln(\sprintf('Question %s: version %d', $id, $version));
        }

        foreach ($report['stimuli'] as $id => $version) {
            $output->writeln(\sprintf('Stimulus %s: version %d', $id, $version));
        }

        foreach ($report['assessments'] as $id) {
            $output->writeln(\sprintf('Assessment %s: saved', $id));
        }

        return Command::SUCCESS;
    }
}
