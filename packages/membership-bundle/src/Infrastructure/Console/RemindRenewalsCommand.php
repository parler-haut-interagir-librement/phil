<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Console;

use Doctrine\ORM\EntityManagerInterface;
use Phil\MembershipBundle\Application\RenewalReminders;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run once a day, by cron or Symfony Scheduler: each membership is reminded once per end. No request flushes around a
 * command: it flushes itself, the members already told even when a listener fails on the next one.
 */
#[AsCommand(name: 'phil:membership:remind-renewals', description: 'Dispatches a reminder for each membership that ends soon')]
final readonly class RemindRenewalsCommand
{
    public function __construct(
        private RenewalReminders $reminders,
        private ClockInterface $clock,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $sent = $this->reminders->send($this->clock->now());
        } finally {
            // A listener that failed in the database closed it: nothing can be written any more.
            if ($this->entityManager->isOpen()) {
                $this->entityManager->flush();
            }
        }

        $io->success(\sprintf(1 === $sent ? '%d renewal reminder dispatched.' : '%d renewal reminders dispatched.', $sent));

        return Command::SUCCESS;
    }
}
