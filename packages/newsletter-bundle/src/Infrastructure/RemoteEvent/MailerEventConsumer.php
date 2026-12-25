<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\RemoteEvent;

use Override;
use Phil\BounceParser\BounceKind;
use Phil\BounceParser\Webhook\ProviderBounce;
use Phil\BounceParser\Webhook\ProviderVerdict;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\Event\Mailer\AbstractMailerEvent;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerDeliveryEvent;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerEngagementEvent;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * The events a mail provider's webhook sends, as Symfony's Webhook component and the provider's Mailer bridge parse
 * them: a deferral is a soft bounce, a spam report a complaint, an unsubscription a request to leave. The type of a
 * bounced or dropped message is read in the provider's payload: only a permanent failure, or one of an unknown type, is a
 * hard bounce, and an address the provider already held as bad is told apart. The delivery is found by the metadata the bundle set on the message.
 *
 * The bundle registers it as the consumer of each webhook route that `bounces.remote_event_consumers` names, one
 * `remote_event.consumer` tag per route.
 */
final readonly class MailerEventConsumer implements ConsumerInterface
{
    public function __construct(
        private BounceHandler $bounces,
    ) {
    }

    #[Override]
    public function consume(RemoteEvent $event): void
    {
        if (!$event instanceof AbstractMailerEvent) {
            return;
        }

        $kind = match (true) {
            $event instanceof MailerDeliveryEvent => $this->delivery($event),
            MailerEngagementEvent::SPAM === $event->getName() => BounceKind::Complaint,
            MailerEngagementEvent::UNSUBSCRIBE === $event->getName() => BounceKind::Feedback,
            default => null,
        };

        if (!$kind instanceof BounceKind) {
            return;
        }

        $delivery = $event->getMetadata()[MessageComposer::METADATA] ?? null;
        // Mailomat names the event where the others name the message, which it puts in the payload.
        $message = $event->getPayload()['messageUuid'] ?? null;
        $this->bounces->handleEvent($kind, $event->getRecipientEmail(), \is_string($delivery) ? $delivery : null, \is_string($message) ? $message : $event->getId(), ProviderBounce::wasSuppressed($event->getPayload()));
    }

    private function delivery(MailerDeliveryEvent $event): ?BounceKind
    {
        if (MailerDeliveryEvent::DEFERRED === $event->getName()) {
            return BounceKind::Soft;
        }

        if (!\in_array($event->getName(), [MailerDeliveryEvent::BOUNCE, MailerDeliveryEvent::DROPPED], true)) {
            return null;
        }

        return match (ProviderBounce::of($event->getPayload(), $event->getReason())) {
            ProviderVerdict::Permanent => BounceKind::Hard,
            ProviderVerdict::Passing => BounceKind::Soft,
            ProviderVerdict::Complaint => BounceKind::Complaint,
            ProviderVerdict::Unsubscribe => BounceKind::Feedback,
            ProviderVerdict::Automatic => null,
        };
    }
}
