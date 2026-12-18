<?php

declare(strict_types=1);

namespace Phil\OutboxBundle\Integration\Mate;

use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\Component\Process\Process;

/**
 * The tool Symfony AI Mate gives a coding agent from this bundle: the state of the outbox, run by the application's
 * own console, as `phil:outbox:dead:show --format=json` writes it — the count of the records by state and the dead
 * records by identifier, type, attempts and death, never their payload, keys or error.
 */
final readonly class OutboxCapabilities
{
    public function __construct(
        private string $rootDir,
        private string $console = 'bin/console',
    ) {
    }

    /**
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-outbox-state', title: 'State of the outbox', description: 'Returns the count of the outbox records by state (pending, delivered, skipped, dead) and the dead records, the oldest first: identifier, type, attempts and since when dead. Never returns a payload, a key or an error.')]
    public function state(): array
    {
        return $this->console('phil:outbox:dead:show');
    }

    /**
     * The report a command of the application writes with --format=json, run by its own console in a process of its
     * own: the agent never reaches the application's services, only what the command chose to write.
     *
     * @return array<mixed>
     */
    private function console(string $command, string ...$arguments): array
    {
        $process = new Process([\PHP_BINARY, $this->console, $command, ...$arguments, '--format=json', '--no-interaction'], $this->rootDir);
        $process->run();

        $report = json_decode($process->getOutput(), true);

        return \is_array($report) ? $report : ['error' => \sprintf('%s wrote no JSON (exit code %d).', $command, $process->getExitCode() ?? -1)];
    }
}
