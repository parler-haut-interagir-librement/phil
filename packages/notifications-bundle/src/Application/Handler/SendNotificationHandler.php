<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Handler;

use Phil\NotificationsBundle\Application\Contract\AudienceProvider;
use Phil\NotificationsBundle\Application\Exception\DeliveryFailed;
use Phil\NotificationsBundle\Application\Exception\UnknownAudience;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\NotificationDispatcher;
use Symfony\Component\Messenger\BatchDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Delivers a notification: to its one recipient at once; to several, or to an audience, through one message per
 * recipient when a bus carries them, so that each is retried alone, or one after the other without a bus. The broadcast
 * channels are posted to once, by the message the application sent.
 *
 * The messages per recipient leave by batches of `PAGE` through Messenger's `BatchDispatcher`: a transport that sends
 * several messages at once (Doctrine, Redis, AMQP, Amazon SQS) makes one request per batch rather than one per
 * recipient. A batch the transport refuses fails the handler, and its retry queues every recipient again: the window of
 * duplicates keeps those already served from getting the notification twice.
 *
 * Without a bus, a recipient no channel reached, or whose transport throws, does not stop the others: the first error is
 * thrown once every recipient was served, before the broadcast, which the retry posts once the recipients are reached.
 */
final readonly class SendNotificationHandler
{
    /** The messages per recipient sent to the transport at once. */
    public const int PAGE = 500;

    /**
     * @param iterable<AudienceProvider> $audiences
     */
    public function __construct(
        private NotificationDispatcher $dispatcher,
        private iterable $audiences = [],
        private ?MessageBusInterface $bus = null,
    ) {
    }

    /**
     * @throws UnknownAudience when no provider supports the audience
     * @throws DeliveryFailed  when no channel reached a recipient and a later attempt may
     * @throws Throwable       what a transport threw for a recipient
     */
    public function __invoke(SendNotification $message): void
    {
        $failure = null;

        if (null === $message->audience && 1 === \count($message->recipients)) {
            $failure = $this->deliver($message, $message->recipients[0]);
        } elseif ($this->bus instanceof MessageBusInterface) {
            $this->queue($message, $this->bus);
        } else {
            foreach ($this->recipients($message) as $recipient) {
                $failed = $this->deliver($message, $recipient);
                $failure ??= $failed;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }

        if ($message->broadcast) {
            $this->dispatcher->broadcast($message);
        }
    }

    private function queue(SendNotification $message, MessageBusInterface $bus): void
    {
        $batches = new BatchDispatcher($bus);
        $messages = [];

        foreach ($this->recipients($message) as $recipient) {
            $messages[] = $message->for($recipient);

            if (self::PAGE === \count($messages)) {
                $batches->dispatch($messages);
                $messages = [];
            }
        }

        $batches->dispatch($messages);
    }

    private function deliver(SendNotification $message, string $recipient): ?Throwable
    {
        try {
            $this->dispatcher->deliver($message, $recipient);
        } catch (Throwable $throwable) {
            return $throwable;
        }

        return null;
    }

    /**
     * @return iterable<string>
     */
    private function recipients(SendNotification $message): iterable
    {
        yield from $message->recipients;

        if (null === $message->audience) {
            return;
        }

        foreach ($this->audiences as $provider) {
            if ($provider->supports($message->audience)) {
                yield from $provider->recipients($message->audience);

                return;
            }
        }

        throw UnknownAudience::named($message->audience);
    }
}
