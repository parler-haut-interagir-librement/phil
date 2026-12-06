<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Infrastructure\Console;

use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs the maintenance of the ideas once: the refresh of the Hot keys still decaying and, when consultations are on,
 * the closing of those fallen due, each in a bounded batch. A cron line or a schedule of the application runs it every
 * few minutes; the options run one part only.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class MaintainCommand
{
    public const string NAME = 'phil:ideas:maintain';

    public const string DESCRIPTION = 'Refreshes the Hot keys of the ideas and closes the consultations fallen due';

    public function __construct(
        private IdeasMaintenance $maintenance,
        private ?Consultations $consultations = null,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Refreshes the Hot keys only')]
        bool $keys = false,
        #[Option(description: 'Closes the consultations fallen due only')]
        bool $consultations = false,
        #[Option(description: 'The most Hot keys refreshed, 1 to 1000')]
        int $limit = 500,
    ): int {
        $all = !$keys && !$consultations;

        try {
            $refreshed = $all || $keys ? $this->maintenance->refreshKeys($limit) : 0;
            $closed = ($all || $consultations) && $this->consultations instanceof Consultations ? $this->consultations->closeDue() : 0;
        } catch (InvalidIdea $invalidIdea) {
            $io->error($invalidIdea->getMessage());

            return Command::INVALID;
        }

        $io->success(\sprintf('%d Hot keys refreshed, %d consultations closed.', $refreshed, $closed));

        return Command::SUCCESS;
    }
}
