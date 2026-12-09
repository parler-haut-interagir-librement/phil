<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Console;

use DateTimeImmutable;
use Override;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:privacy:anonymizations --format=markdown
 *     bin/console phil:privacy:anonymizations --due.
 *
 * The register of anonymizations, the oldest line first: a Markdown table to hand to the Commission that asks for it,
 * or JSON. Each line gives its status on the day: a line without an analysis is not anonymized. With `--due`, only the
 * lines whose reassessment has come, and the command fails when there is one, for a check run by cron.
 */
#[AsCommand(name: 'phil:privacy:anonymizations', description: 'Prints the register of anonymizations')]
final class AnonymizationsCommand extends Command
{
    public function __construct(
        private readonly AnonymizationRegister $register,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'markdown or json', 'markdown')
            ->addOption('due', null, InputOption::VALUE_NONE, 'Only the lines whose reassessment has come; fails when there is one');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $format = $input->getOption('format');

        if ('markdown' !== $format && 'json' !== $format) {
            $output->writeln('The format is markdown or json.');

            return Command::INVALID;
        }

        $now = $this->clock->now();
        $due = true === $input->getOption('due');
        $rows = array_map(fn (AnonymizationEntry $entry): array => $this->row($entry, $now), $due ? $this->register->dueBy($now) : $this->register->all());

        if ('json' === $format) {
            $output->writeln(json_encode($rows, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
        } else {
            $output->writeln('| Identifier | Information | Purposes (s. 3) | Supervisor (s. 4) | Techniques and measures (s. 6) | Analysed (s. 7) | Reassessed (s. 8) | Next reassessment | Status | Recorded |');
            $output->writeln('|'.str_repeat('---|', 10));

            foreach ($rows as $row) {
                $output->writeln('| '.implode(' | ', array_map(static fn (?string $value): string => str_replace(['|', "\r\n", "\n", "\r"], ['\|', '<br>', '<br>', '<br>'], $value ?? ''), $row)).' |');
            }
        }

        return $due && [] !== $rows ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return array{id: string, information: string, purposes: string, supervisor: string, techniques: string, analysed_at: string|null, reassessed_at: string|null, next_reassessment_at: string|null, status: string, recorded_at: string}
     */
    private function row(AnonymizationEntry $entry, DateTimeImmutable $now): array
    {
        return [
            'id' => $entry->id,
            'information' => $entry->information,
            'purposes' => $entry->purposes,
            'supervisor' => $entry->supervisor,
            'techniques' => $entry->techniques,
            'analysed_at' => $entry->analysedAt?->format(\DATE_ATOM),
            'reassessed_at' => $entry->reassessedAt?->format(\DATE_ATOM),
            'next_reassessment_at' => $entry->nextReassessmentAt?->format(\DATE_ATOM),
            'status' => $entry->status($now)->value,
            'recorded_at' => $entry->recordedAt->format(\DATE_ATOM),
        ];
    }
}
