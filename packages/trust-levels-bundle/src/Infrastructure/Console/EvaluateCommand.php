<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Console;

use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\TrustChange;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Evaluates the members named, or every member the activity source lists.
 */
#[AsCommand(name: 'phil:trust-levels:evaluate', description: 'Evaluates the trust level of the members named, or of every member')]
final readonly class EvaluateCommand
{
    public function __construct(
        private Evaluations $evaluations,
    ) {
    }

    /**
     * @param list<string> $members
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'The members to evaluate; every member when none is named')]
        array $members = [],
        #[Option(description: 'How many members a page of the activity source holds, 1 to 1000')]
        int $batch = 500,
    ): int {
        if ([] === $members) {
            $report = $this->evaluations->evaluateAll($batch);
            $io->success(\sprintf('%d members evaluated, %d changed level, %d skipped.', $report->evaluated, $report->changed, $report->skipped));

            return 0 === $report->skipped ? Command::SUCCESS : Command::FAILURE;
        }

        $failed = false;

        foreach ($members as $member) {
            try {
                $change = $this->evaluations->evaluate($member);
            } catch (TrustLevelsExceptionInterface $exception) {
                $io->error(\sprintf('%s: %s', $member, $exception->getMessage()));
                $failed = true;

                continue;
            }

            $io->writeln($change instanceof TrustChange
                ? \sprintf('%s: %s → %s', $member, $change->from, $change->to)
                : \sprintf('%s: unchanged', $member));
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
