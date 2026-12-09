<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Console;

use DateInterval;
use DateTimeImmutable;
use Exception;
use Override;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationStatus;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Identifier;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:privacy:anonymization --information="Orders of 2025, by postal area" --purposes="Yearly sales study" --supervisor="Jane Roe, statistician"
 *     bin/console phil:privacy:anonymization --id=0193… --techniques="Generalisation to the postal area; groups under 10 suppressed" --analysed=2026-11-20
 *     bin/console phil:privacy:anonymization --id=0193… --reassessed=2027-11-18.
 *
 * Records a line of the register of anonymizations (section 9 of the Québec *Regulation respecting the anonymization
 * of personal information*), or, with `--id`, updates it: the options given replace those values, the others stay. The
 * analysis of the re-identification risks and its reassessments are the work of the qualified person; the command keeps
 * their dates and sets the next reassessment, `reassess_every` after the last analysis unless `--next-reassessment`
 * gives it.
 */
#[AsCommand(name: 'phil:privacy:anonymization', description: 'Records or updates a line of the register of anonymizations')]
final class AnonymizationCommand extends Command
{
    public function __construct(
        private readonly AnonymizationRegister $register,
        private readonly ClockInterface $clock,
        private readonly string $reassessEvery,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'The line to update; a new line without it')
            ->addOption('information', null, InputOption::VALUE_REQUIRED, 'A description of the personal information anonymized')
            ->addOption('purposes', null, InputOption::VALUE_REQUIRED, 'What the anonymized information is used for, set before anonymizing (section 3)')
            ->addOption('supervisor', null, InputOption::VALUE_REQUIRED, 'The qualified person who supervises the process (section 4)')
            ->addOption('techniques', null, InputOption::VALUE_REQUIRED, 'The techniques used, and the protection and security measures (section 6)')
            ->addOption('analysed', null, InputOption::VALUE_REQUIRED, 'When the analysis of the re-identification risks was completed (section 7)')
            ->addOption('reassessed', null, InputOption::VALUE_REQUIRED, 'When that analysis was last updated (section 8)')
            ->addOption('next-reassessment', null, InputOption::VALUE_REQUIRED, 'When it is to be reassessed next; reassess_every after the last analysis by default');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = $this->text($input, 'id');
        $previous = null === $id ? null : $this->register->find($id);

        if (null !== $id && !$previous instanceof AnonymizationEntry) {
            $output->writeln('No line of the register of anonymizations has that identifier.');

            return Command::FAILURE;
        }

        $now = $this->clock->now();

        try {
            $analysed = $this->moment($input, 'analysed');
            $reassessed = $this->moment($input, 'reassessed');
            $analysedAt = $analysed ?? $previous?->analysedAt;
            $reassessedAt = $reassessed ?? $previous?->reassessedAt;
            // An analysis or a reassessment given now starts a new period from its date, the reassessment's when both
            // are; otherwise the date already set stays.
            $renewal = $reassessed ?? $analysed;
            $next = $this->moment($input, 'next-reassessment')
                ?? $renewal?->add(new DateInterval($this->reassessEvery))
                ?? $previous?->nextReassessmentAt;

            $entry = new AnonymizationEntry(
                $previous->id ?? Identifier::generate(),
                $this->text($input, 'information') ?? $previous->information ?? '',
                $this->text($input, 'purposes') ?? $previous->purposes ?? '',
                $this->text($input, 'supervisor') ?? $previous->supervisor ?? '',
                $this->text($input, 'techniques') ?? $previous->techniques ?? '',
                $analysedAt,
                $reassessedAt,
                $next,
                $now,
            );
        } catch (InvalidPrivacyValue $invalidPrivacyValue) {
            $output->writeln($invalidPrivacyValue->getMessage());

            return Command::INVALID;
        }

        $this->register->save($entry);

        $nextReassessmentAt = $entry->nextReassessmentAt;

        $output->writeln(match (true) {
            !$nextReassessmentAt instanceof DateTimeImmutable => \sprintf('Line %s recorded, not anonymized: until the analysis of the re-identification risks is recorded (section 7), the information stays personal. Record it with phil:privacy:anonymization --id=%s --techniques=… --analysed=<date>.', $entry->id, $entry->id),
            AnonymizationStatus::ReassessmentDue === $entry->status($now) => \sprintf('Line %s recorded; its reassessment was due on %s (section 8).', $entry->id, $nextReassessmentAt->format('Y-m-d')),
            default => \sprintf('Line %s recorded, anonymized; next reassessment on %s (section 8).', $entry->id, $nextReassessmentAt->format('Y-m-d')),
        });

        return Command::SUCCESS;
    }

    private function moment(InputInterface $input, string $option): ?DateTimeImmutable
    {
        $value = $this->text($input, $option);

        if (null === $value) {
            return null;
        }

        try {
            return new DateTimeImmutable($value, $this->clock->now()->getTimezone());
        } catch (Exception) {
            throw InvalidPrivacyValue::because(\sprintf('--%s is a date, such as 2026-11-20 or "2026-11-20 14:30".', $option));
        }
    }

    private function text(InputInterface $input, string $option): ?string
    {
        $value = $input->getOption($option);

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
