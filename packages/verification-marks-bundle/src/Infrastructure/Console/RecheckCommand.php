<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Console;

use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks again the links and domains whose last check is old enough, from a cron job when Symfony Scheduler is not
 * used. One run checks one batch; a site that cannot be read is counted apart and tried at the next run.
 */
#[AsCommand(name: self::NAME, description: 'Checks again the links and domains of the verification marks')]
final readonly class RecheckCommand
{
    public const string NAME = 'phil:verification-marks:recheck';

    public function __construct(
        private ProofChecks $checks,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $report = $this->checks->recheckDue();
        $io->success(\sprintf('%d marks checked: %d confirmed, %d revoked, %d unreachable.', $report->total(), $report->confirmed, $report->revoked, $report->unreachable));

        return Command::SUCCESS;
    }
}
