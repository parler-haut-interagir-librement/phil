<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Integration\Mate;

use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\Component\Process\Process;

/**
 * The tool Symfony AI Mate gives a coding agent from this bundle: whether the audit trail holds, run by the
 * application's own console, as `phil:audit:verify --format=json` writes it — segments, states and breaks, never the
 * facts of a row.
 */
final readonly class AuditCapabilities
{
    public function __construct(
        private string $rootDir,
        private string $console = 'bin/console',
    ) {
    }

    /**
     * @param list<string> $segments the segments to verify; every segment when empty
     *
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-audit-verify', title: 'Audit trail verification', description: 'Verifies the hash chain of the audit trail against its anchors and returns each segment (holds, explained, broken) with its breaks, the number of alarms and of explained breaks, and whether the trail holds. Never returns the facts recorded.')]
    public function verify(array $segments = []): array
    {
        return $this->console('phil:audit:verify', ...$segments);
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
