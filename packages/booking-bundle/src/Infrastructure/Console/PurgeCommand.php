<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Console;

use DateInterval;
use Phil\BookingBundle\Domain\Repository\BookingLinkRepository;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\BookingBundle\Domain\Repository\TimeProposalRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the names, addresses and notes of the appointments ended for longer than the retention, and the private links
 * and proposals expired for as long. The reservations stay, without anything of the person.
 */
#[AsCommand('phil:booking:purge', 'Delete the personal data of past appointments, and expired links and proposals')]
final readonly class PurgeCommand
{
    public function __construct(
        private GuestAppointmentRepository $guests,
        private BookingLinkRepository $links,
        private TimeProposalRepository $proposals,
        private ClockInterface $clock,
        private int $retentionDays,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $before = $this->clock->now()->sub(new DateInterval(\sprintf('P%dD', $this->retentionDays)));
        $io->success(\sprintf('%d appointments, %d links and %d proposals deleted.', $this->guests->purge($before), $this->links->purge($before), $this->proposals->purge($before)));

        return Command::SUCCESS;
    }
}
