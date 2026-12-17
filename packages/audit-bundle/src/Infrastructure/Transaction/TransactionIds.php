<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Transaction;

use Override;
use Phil\AuditBundle\Application\Contract\TransactionScope;
use Phil\AuditBundle\Domain\Chain\Transaction;
use Symfony\Component\HttpKernel\Event\KernelEvent;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A random identifier for each unit of work: the main request, from `kernel.request` to `kernel.terminate`; a console
 * command; a message a worker handles. Units nest — a worker inside `messenger:consume`, a command run by another —, and
 * the innermost one names the events; when it ends, the one around it does again. A message sent to a transport carries
 * the unit that sent it in a `TransactionStamp`, and the worker that handles it opens that same unit again, so that a
 * request and the messages it sent are read together.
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
     * Stamps a message leaving for a transport with the current unit of work; a message stamped already — sent again
     * for a retry — keeps its own.
     */
    public function onSend(SendMessageToTransportsEvent $event): void
    {
        $current = $this->current();
        $envelope = $event->getEnvelope();

        if (null !== $current && !$envelope->last(TransactionStamp::class) instanceof StampInterface) {
            $event->setEnvelope($envelope->with(new TransactionStamp($current)));
        }
    }

    /**
     * Opens the unit of work of a message a worker received: the one its stamp names, or a new one. A stamp read from
     * a transport is not trusted: one that is not an identifier of {@see Transaction::PATTERN} opens a new unit.
     */
    public function onReceived(WorkerMessageReceivedEvent $event): void
    {
        $stamped = $event->getEnvelope()->last(TransactionStamp::class)?->transactionId;

        if (null !== $stamped && Transaction::isValid($stamped)) {
            $this->open[] = $stamped;

            return;
        }

        $this->begin();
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
