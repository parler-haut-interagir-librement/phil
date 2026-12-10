<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Console;

use Phil\SearchConsole\Exception\SearchConsoleException;
use Phil\SearchConsoleBundle\Application\DailyCopy;
use Phil\SearchConsoleBundle\Application\Properties;
use Phil\SearchConsoleBundle\Domain\Exception\SearchConsoleBundleException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Copies the properties named, or every property, now: the first copy after installing the bundle, or one missed.
 */
#[AsCommand(name: 'phil:search-console:copy', description: 'Copies the figures of Search Console properties into the store')]
final readonly class CopyCommand
{
    public function __construct(
        private Properties $properties,
        private DailyCopy $copy,
    ) {
    }

    /**
     * @param list<string> $properties
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The names of the properties in the configuration; every property when none is given.')]
        array $properties = [],
    ): int {
        $status = Command::SUCCESS;

        foreach ([] === $properties ? $this->properties->names() : $properties as $name) {
            try {
                $report = $this->copy->copy($name);
            } catch (SearchConsoleBundleException|SearchConsoleException $failure) {
                $io->error(\sprintf('%s: %s', $name, $failure->getMessage()));
                $status = Command::FAILURE;

                continue;
            }

            foreach ($report->types as $copy) {
                $io->writeln(\sprintf(
                    '%s, %s: %s, %d days and %d rows written, final up to %s%s.',
                    $name,
                    $copy->type->value,
                    null === $copy->range ? 'up to date' : $copy->range->start.' to '.$copy->range->end,
                    $copy->days,
                    $copy->rows,
                    $copy->lastFinalDay ?? 'no day',
                    $copy->truncated ? ', rows cut at the limit' : '',
                ));
            }
        }

        return $status;
    }
}
