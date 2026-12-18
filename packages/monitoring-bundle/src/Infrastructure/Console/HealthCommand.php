<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\Console;

use DateTimeInterface;
use Override;
use Phil\MonitoringBundle\Application\HealthChecker;
use Phil\MonitoringBundle\Domain\ValueObject\CheckResult;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:monitoring:health.
 *
 * Runs every check and prints one line each, then the overall status; fails while a check is down. With --format=json,
 * the report of the details endpoint: the status, when it was checked and each check.
 */
#[AsCommand(name: 'phil:monitoring:health', description: 'Runs the health checks of the site')]
final class HealthCommand extends Command
{
    public function __construct(
        private readonly HealthChecker $checker,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'txt, or json: the status and each check', 'txt');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->checker->report();

        if ('json' === $input->getOption('format')) {
            $output->writeln(json_encode([
                'status' => $report->status()->value,
                'checked_at' => $report->checkedAt->format(DateTimeInterface::ATOM),
                'checks' => array_map(static fn (CheckResult $result): array => [
                    'name' => $result->name,
                    'status' => $result->status()->value,
                    'summary' => $result->outcome->summary,
                    'duration_ms' => $result->durationMilliseconds,
                    'incident_since' => $result->incidentSince?->format(DateTimeInterface::ATOM),
                ], $report->results),
            ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

            return $report->status()->isAvailable() ? Command::SUCCESS : Command::FAILURE;
        }

        foreach ($report->results as $result) {
            $output->writeln(\sprintf('%s: %s, %d ms%s', $result->name, $result->status()->value, $result->durationMilliseconds, '' === $result->outcome->summary ? '' : ' — '.$result->outcome->summary));
        }

        $output->writeln(\sprintf('Overall: %s', $report->status()->value));

        return $report->status()->isAvailable() ? Command::SUCCESS : Command::FAILURE;
    }
}
