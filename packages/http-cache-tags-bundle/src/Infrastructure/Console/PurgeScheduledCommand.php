<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Infrastructure\Console;

use DateInterval;
use DateTimeImmutable;
use Phil\HttpCacheTagsBundle\Application\Contract\PurgeCursor;
use Phil\HttpCacheTagsBundle\Application\Invalidator;
use Phil\HttpCacheTagsBundle\Application\ScheduledChanges;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:http-cache-tags:purge-scheduled`: purges the tags of the entities published or withdrawn by schedule within
 * the window, run every minute or so. The window overlaps the previous run on purpose, and goes back to the last one that
 * succeeded, up to a day: a late run then misses nothing, and a tag purged twice costs one more call.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class PurgeScheduledCommand
{
    public const string NAME = 'phil:http-cache-tags:purge-scheduled';

    public const string DESCRIPTION = 'Purges the tags of the entities published or withdrawn by schedule';

    private const int LONGEST_WINDOW = 86_400;

    /** How much of the last successful run is looked at again, for a change written while it ran. */
    private const int OVERLAP = 60;

    /**
     * @param iterable<ScheduledChanges> $schedules
     */
    public function __construct(
        private Invalidator $invalidator,
        private iterable $schedules,
        private ?ClockInterface $clock,
        private ?PurgeCursor $cursor = null,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How far back to look, in seconds, 60 to 86 400: longer than the time between two runs.')]
        int $window = 300,
    ): int {
        if ($window < 60 || $window > self::LONGEST_WINDOW) {
            $output->writeln(\sprintf('The window is 60 to 86 400 seconds; %d is not.', $window));

            return Command::INVALID;
        }

        if (!$this->clock instanceof ClockInterface) {
            $output->writeln('The command reads the time from a PSR-20 clock: run "composer require symfony/clock".');

            return Command::FAILURE;
        }

        $until = $this->clock->now();
        $since = $this->before($until, $window);
        $last = $this->cursor?->last();

        if ($last instanceof DateTimeImmutable) {
            $oldest = $this->before($until, self::LONGEST_WINDOW);
            $since = max($oldest, min($since, $this->before($last, self::OVERLAP)));

            if ($last < $oldest) {
                $output->writeln('The last successful run is more than a day old: only the changes of the last 24 hours are purged. Clear the HTTP cache.');
            }
        }

        $changes = 0;
        $isScheduled = false;

        foreach ($this->schedules as $schedule) {
            $isScheduled = true;

            foreach ($schedule->changedBetween($since, $until) as $entity) {
                $this->invalidator->invalidateEntity($entity);
                ++$changes;
            }
        }

        if (!$isScheduled) {
            $output->writeln('No ScheduledChanges service was found: nothing scheduled is purged.');

            return Command::SUCCESS;
        }

        // Throws when the cache refuses: the cursor stays, and the next run asks for the whole period again.
        $purged = $this->invalidator->flush();
        $this->cursor?->advance($until);
        $output->writeln(\sprintf('%d scheduled changes, %d tags purged.', $changes, $purged));

        return Command::SUCCESS;
    }

    private function before(DateTimeImmutable $moment, int $seconds): DateTimeImmutable
    {
        return $moment->sub(new DateInterval(\sprintf('PT%dS', $seconds)));
    }
}
