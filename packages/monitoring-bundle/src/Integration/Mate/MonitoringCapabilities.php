<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Integration\Mate;

use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\Component\Process\Process;

/**
 * The tool Symfony AI Mate gives a coding agent from this bundle: the health checks of the site, run by the application's
 * own console, as `phil:monitoring:health --format=json` writes them. A check that throws is reported by the class of
 * its exception, never by its message.
 */
final readonly class MonitoringCapabilities
{
    public function __construct(
        private string $rootDir,
        private string $console = 'bin/console',
    ) {
    }

    /**
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-monitoring-health', title: 'Health checks of the site', description: 'Runs every health check of the site and returns its status (up, degraded, down), when it was checked, and each check with its status, summary, duration and the start of its incident.')]
    public function health(): array
    {
        return $this->console('phil:monitoring:health');
    }

    /**
     * The report a command of the application writes with --format=json, run by its own console in a process of its
     * own: the agent never reaches the application's services, only what the command chose to write.
     *
     * @return array<mixed>
     */
    private function console(string $command, string ...$arguments): array
    {
        // After --, an argument that starts with a dash stays an argument, never an option of the command.
        $process = new Process([\PHP_BINARY, $this->console, $command, '--format=json', '--no-interaction', ...([] === $arguments ? [] : ['--', ...$arguments])], $this->rootDir);
        $process->run();

        $report = json_decode($process->getOutput(), true);

        return \is_array($report) ? $report : ['error' => \sprintf('%s wrote no JSON (exit code %d).', $command, $process->getExitCode() ?? -1)];
    }
}
