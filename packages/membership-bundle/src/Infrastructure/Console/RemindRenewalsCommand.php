<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Console;

use Phil\MembershipBundle\Application\RenewalReminders;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run once a day, by cron or Symfony Scheduler: each membership is reminded once per end.
 */
#[AsCommand(name: 'phil:membership:remind-renewals', description: 'Dispatches a reminder for each membership that ends soon')]
final readonly class RemindRenewalsCommand
{
    public function __construct(
        private RenewalReminders $reminders,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d renewal reminders dispatched.', $this->reminders->send($this->clock->now())));

        return Command::SUCCESS;
    }
}
