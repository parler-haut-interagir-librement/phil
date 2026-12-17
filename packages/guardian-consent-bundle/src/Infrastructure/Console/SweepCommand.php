<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Console;

use Phil\GuardianConsent\GuardianConsent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The daily work of the library, for the application's scheduler: the requests left unanswered past their retention
 * erased, and the members who reached the age of consent told.
 */
#[AsCommand(name: self::NAME, description: 'Erases the unanswered requests past their retention and tells the members who reached the age of consent')]
final readonly class SweepCommand
{
    public const string NAME = 'phil:guardian-consent:sweep';

    public function __construct(
        private GuardianConsent $consent,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'The most records of each kind one run handles, 1 to 1000')] int $limit = 100): int
    {
        $report = $this->consent->sweep($limit);
        $io->success(\sprintf('%d unanswered requests erased, %d members told of the handover.', $report->erasedRequests, $report->handoverNotices));

        return Command::SUCCESS;
    }
}
