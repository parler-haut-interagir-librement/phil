<?php

declare(strict_types=1);

namespace Phil\Migration;

use Doctrine\Migrations\Metadata\MigrationPlan;
use Doctrine\Migrations\Metadata\MigrationPlanList;
use Doctrine\Migrations\Migrator;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\AlphabeticalComparator;
use Doctrine\Migrations\Version\Comparator;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use Phil\Migration\Contract\PendingAnnouncements;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Decorates the migrator: once a run succeeds, the migrations that ran to the end are announced together, in one
 * release.
 *
 * A failed run announces nothing. The announcements of the migrations it leaves in place wait for the next run up that
 * succeeds, and go with it, in the order of the versions; those of a migration run again since are replaced, those of a
 * migration reverted since are forgotten. A failed run that was all or nothing leaves nothing, and a dry run changes
 * nothing. A failure of what keeps them is logged: the migrations matter more.
 */
final readonly class AnnouncingMigrator implements Migrator
{
    private LoggerInterface $logger;

    public function __construct(
        private Migrator $migrator,
        private Announcements $announcements,
        private Announcer $announcer,
        private PendingAnnouncements $pending,
        ?LoggerInterface $logger = null,
        private Comparator $comparator = new AlphabeticalComparator(),
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function migrate(MigrationPlanList $migrationsPlan, MigratorConfiguration $migratorConfiguration): array
    {
        $this->announcements->clear();

        try {
            $sql = $this->migrator->migrate($migrationsPlan, $migratorConfiguration);
        } catch (Throwable $throwable) {
            if (!$migratorConfiguration->isDryRun() && !$migratorConfiguration->isAllOrNothing()) {
                $this->keep($migrationsPlan);
            }

            $this->announcements->clear();

            throw $throwable;
        }

        if (!$migratorConfiguration->isDryRun() && [] !== $migrationsPlan->getItems()) {
            $this->announce($migrationsPlan);
        }

        $this->announcements->clear();

        return $sql;
    }

    private function keep(MigrationPlanList $plan): void
    {
        $ran = $this->ranToTheEnd($plan);

        if (Direction::UP === $plan->getDirection()) {
            $this->settle($ran, $this->announcements->releases($ran), 'The announcements of {migrations} are lost, they could not be kept for the next run: {reason}');
        } else {
            $this->forget($ran);
        }
    }

    private function announce(MigrationPlanList $plan): void
    {
        $ran = $this->ranToTheEnd($plan);
        $releases = $this->announcements->releases($ran);

        if (Direction::UP === $plan->getDirection()) {
            $releases += array_diff_key($this->takeWaiting(), array_flip($ran));
            uksort($releases, fn (string $a, string $b): int => $this->comparator->compare(new Version($a), new Version($b)));
        } else {
            $this->forget($ran);
        }

        $release = Release::joining($releases);

        if (!$release->isEmpty()) {
            $this->announcer->announce($release);
        }
    }

    /**
     * What waits, no longer kept: forgotten before it is sent, so that it never goes twice.
     *
     * @return array<string, Release>
     */
    private function takeWaiting(): array
    {
        try {
            $waiting = $this->pending->all();

            if ([] !== $waiting) {
                $this->pending->replace([]);
            }

            return $waiting;
        } catch (Throwable $throwable) {
            $this->logger->error('The announcements that wait since a failed run could not be taken, and are not sent: {reason}', [
                'reason' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);

            return [];
        }
    }

    /**
     * @param list<string> $reverted
     */
    private function forget(array $reverted): void
    {
        $this->settle($reverted, [], 'The announcements of {migrations}, reverted, may still wait: {reason}');
    }

    /**
     * Replaces what waits for the migrations that ran.
     *
     * @param list<string>           $ran
     * @param array<string, Release> $releases
     */
    private function settle(array $ran, array $releases, string $failure): void
    {
        if ([] === $ran) {
            return;
        }

        try {
            $waiting = $this->pending->all();
            $kept = array_diff_key($waiting, array_flip($ran)) + $releases;

            if ([] !== $waiting || [] !== $kept) {
                $this->pending->replace($kept);
            }
        } catch (Throwable $throwable) {
            $this->logger->error($failure, [
                'migrations' => implode(', ', $ran),
                'reason' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function ranToTheEnd(MigrationPlanList $plan): array
    {
        $ran = [];

        foreach ($plan->getItems() as $item) {
            if ($this->isDone($item)) {
                $ran[] = (string) $item->getVersion();
            }
        }

        return $ran;
    }

    private function isDone(MigrationPlan $item): bool
    {
        $result = $item->getResult();

        return $result instanceof ExecutionResult && !$result->isSkipped() && !$result->hasError();
    }
}
