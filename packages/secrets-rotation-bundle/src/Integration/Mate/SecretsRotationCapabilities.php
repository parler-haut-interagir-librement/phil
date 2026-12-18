<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Integration\Mate;

use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\Component\Process\Process;

/**
 * The tool Symfony AI Mate gives a coding agent from this bundle: where each secret stands, read by the application's
 * own console in a process of its own, as `phil:secrets-rotation:status --format=json` writes it. Versions, ages,
 * dates and counts of keys: never a key, whatever the agent asks.
 */
final readonly class SecretsRotationCapabilities
{
    public function __construct(
        private string $rootDir,
        private string $console = 'bin/console',
    ) {
    }

    /**
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-secrets-rotation-status', title: 'State of the key rings', description: 'Where each secret of the inventory stands: its version, its age in days, when its next rotation is due and whether it is overdue, the rotation in flight, and how many keys its ring holds and how many are compromised. Never a key.')]
    public function status(): array
    {
        $process = new Process([\PHP_BINARY, $this->console, 'phil:secrets-rotation:status', '--format=json', '--no-interaction'], $this->rootDir);
        $process->run();

        $status = json_decode($process->getOutput(), true);

        return \is_array($status) ? $status : ['error' => \sprintf('phil:secrets-rotation:status wrote no JSON (exit code %d).', $process->getExitCode() ?? -1)];
    }
}
