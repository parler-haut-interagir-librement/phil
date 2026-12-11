<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Messenger;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Application\Message\AuditRecorded;
use Phil\AuditBundle\Domain\Chain\Facts;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * The life of Messenger messages, recorded in one segment: `messenger.sent` with the transports, `messenger.handled`
 * and `messenger.failed` with the receiver, a failure with the class of its error and whether it will be retried.
 * The message is named by its class, never its content. The bundle's own `AuditRecorded` is never recorded: each row
 * would dispatch another.
 */
final readonly class MessengerAuditListener
{
    /**
     * @param list<class-string> $excluded message classes not recorded, with their subclasses
     */
    public function __construct(
        private AuditTrail $trail,
        private string $segment,
        private array $excluded = [],
        private ?ActorResolver $actors = null,
    ) {
    }

    public function onSent(SendMessageToTransportsEvent $event): void
    {
        $this->record('messenger.sent', $event->getEnvelope(), ['transports' => implode(',', array_keys($event->getSenders()))]);
    }

    public function onHandled(WorkerMessageHandledEvent $event): void
    {
        $this->record('messenger.handled', $event->getEnvelope(), ['receiver' => $event->getReceiverName()]);
    }

    public function onFailed(WorkerMessageFailedEvent $event): void
    {
        $error = $event->getThrowable();

        // The handler's own exception, rather than the wrapper every failed handling is.
        if ($error instanceof HandlerFailedException) {
            $error = array_first($error->getWrappedExceptions()) ?? $error;
        }

        $this->record('messenger.failed', $event->getEnvelope(), [
            'receiver' => $event->getReceiverName(),
            'error' => $error::class,
            'will_retry' => $event->willRetry(),
        ]);
    }

    /**
     * @param array<string, bool|string> $fields
     */
    private function record(string $action, Envelope $envelope, array $fields): void
    {
        $message = $envelope->getMessage();

        foreach ([AuditRecorded::class, ...$this->excluded] as $excluded) {
            if ($message instanceof $excluded) {
                return;
            }
        }

        $this->trail->record($this->segment, ['message' => $message::class, ...$fields], Facts::of($action, $this->actors?->current()));
    }
}
