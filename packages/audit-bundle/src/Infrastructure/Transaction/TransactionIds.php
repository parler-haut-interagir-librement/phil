<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Transaction;

use Override;
use Phil\AuditBundle\Application\Contract\TransactionScope;
use Symfony\Component\HttpKernel\Event\KernelEvent;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A random identifier for each unit of work: the main request, from `kernel.request` to `kernel.terminate`; a console
 * command; a message a worker handles. Units nest — a worker inside `messenger:consume`, a command run by another —, and
 * the innermost one names the events; when it ends, the one around it does again.
 */
final class TransactionIds implements TransactionScope, ResetInterface
{
    /**
     * @var list<string>
     */
    private array $open = [];

    /**
     * Opens a unit of work for the main request; a sub-request belongs to the main one.
     */
    public function onRequest(KernelEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->begin();
        }
    }

    /**
     * Opens a unit of work, with 128 random bits.
     */
    public function begin(): void
    {
        $this->open[] = sodium_bin2hex(random_bytes(16));
    }

    /**
     * Closes the innermost unit of work.
     */
    public function end(): void
    {
        array_pop($this->open);
    }

    #[Override]
    public function current(): ?string
    {
        return array_last($this->open);
    }

    /**
     * A unit of work left open by an error ends with the service, between two requests of a long-running process.
     */
    #[Override]
    public function reset(): void
    {
        $this->open = [];
    }
}
