<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Console;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Domain\Chain\Facts;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;

/**
 * The end of each console command, recorded in one segment as `console.command`: its name, its exit code, and the
 * signal that interrupted it, if one did. Never its arguments nor its options, which may carry anything.
 */
final readonly class ConsoleAuditListener
{
    /**
     * @param list<string> $excluded names of commands not recorded, such as a scheduler's that runs every minute
     */
    public function __construct(
        private AuditTrail $trail,
        private string $segment,
        private array $excluded = [],
        private ?ActorResolver $actors = null,
    ) {
    }

    public function __invoke(ConsoleTerminateEvent $event): void
    {
        $name = $event->getCommand()?->getName();

        if (null === $name || \in_array($name, $this->excluded, true)) {
            return;
        }

        $this->trail->record($this->segment, [
            'command' => $name,
            'exit_code' => $event->getExitCode(),
            'signal' => $event->getInterruptingSignal(),
        ], Facts::of('console.command', $this->actors?->current()));
    }
}
