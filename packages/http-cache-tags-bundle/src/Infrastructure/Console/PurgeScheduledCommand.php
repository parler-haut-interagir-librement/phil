<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Infrastructure\Console;

use DateInterval;
use Phil\HttpCacheTagsBundle\Application\Invalidator;
use Phil\HttpCacheTagsBundle\Application\ScheduledChanges;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:http-cache-tags:purge-scheduled`: purges the tags of the entities published or withdrawn by schedule within
 * the window, run every minute or so. The window overlaps the previous run on purpose: a late run then misses nothing,
 * and a tag purged twice costs one more call.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class PurgeScheduledCommand
{
    public const string NAME = 'phil:http-cache-tags:purge-scheduled';

    public const string DESCRIPTION = 'Purges the tags of the entities published or withdrawn by schedule';

    /**
     * @param iterable<ScheduledChanges> $schedules
     */
    public function __construct(
        private Invalidator $invalidator,
        private iterable $schedules,
        private ?ClockInterface $clock,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How far back to look, in seconds, 60 to 86 400: longer than the time between two runs.')]
        int $window = 300,
    ): int {
        if ($window < 60 || $window > 86_400) {
            $output->writeln(\sprintf('The window is 60 to 86 400 seconds; %d is not.', $window));

            return Command::INVALID;
        }

        if (!$this->clock instanceof ClockInterface) {
            $output->writeln('The command reads the time from a PSR-20 clock: run "composer require symfony/clock".');

            return Command::FAILURE;
        }

        $until = $this->clock->now();
        $since = $until->sub(new DateInterval(\sprintf('PT%dS', $window)));
        $changes = 0;

        foreach ($this->schedules as $schedule) {
            foreach ($schedule->changedBetween($since, $until) as $entity) {
                $this->invalidator->invalidateEntity($entity);
                ++$changes;
            }
        }

        $output->writeln(\sprintf('%d scheduled changes, %d tags purged.', $changes, $this->invalidator->flush()));

        return Command::SUCCESS;
    }
}
