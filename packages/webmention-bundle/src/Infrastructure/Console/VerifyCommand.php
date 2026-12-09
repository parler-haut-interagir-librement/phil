<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Console;

use Phil\WebmentionBundle\Application\Verifier;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Verifies the mentions due, the oldest first: run it often, from a scheduler or cron.
 */
#[AsCommand(name: 'phil:webmention:verify', description: 'Verifies the Webmentions received and not yet verified')]
final readonly class VerifyCommand
{
    public function __construct(
        private Verifier $verifier,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'How many mentions to verify, at most')] int $limit = 50): int
    {
        if ($limit < 1) {
            $io->error('The limit is a positive number.');

            return Command::INVALID;
        }

        $counts = [];

        foreach ($this->verifier->verifyDue($limit) as $mention) {
            $counts[$mention->status->value] = ($counts[$mention->status->value] ?? 0) + 1;
        }

        ksort($counts);
        $io->success(\sprintf('%d mentions verified%s.', array_sum($counts), implode('', array_map(static fn (string $status, int $count): string => \sprintf(', %s: %d', $status, $count), array_keys($counts), $counts))));

        return Command::SUCCESS;
    }
}
