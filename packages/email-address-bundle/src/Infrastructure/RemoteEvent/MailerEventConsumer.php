<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Infrastructure\RemoteEvent;

use Override;
use Phil\BounceParser\Webhook\ProviderBounce;
use Phil\BounceParser\Webhook\ProviderVerdict;
use Phil\EmailAddressBundle\Application\Bounces\BounceNotices;
use Phil\EmailAddressBundle\Application\Bounces\BounceRules;
use Phil\EmailAddressBundle\Domain\NoticeKind;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\Event\Mailer\AbstractMailerEvent;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerDeliveryEvent;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerEngagementEvent;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * The events of a mail provider's webhook, as the Webhook component and the provider's Mailer bridge parse them, sent
 * to the same bounce rules as the messages of the bounce mailbox: a deferral is soft, a spam report a complaint, an
 * unsubscription a request to leave. The type of a bounced or dropped message is read in the provider's payload: only a
 * permanent failure, or one of an unknown type, is hard. The other events — delivered, opened, clicked — give no notice.
 *
 * The Webhook component checked the provider's signature before the event got here: its complaints are authenticated.
 * The recipient identifier is read from the message metadata, under the key the configuration names.
 */
final readonly class MailerEventConsumer implements ConsumerInterface
{
    public function __construct(
        private BounceNotices $notices,
        private BounceRules $rules,
        private ?string $recipientMetadata = null,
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
            MailerEngagementEvent::SPAM === $event->getName() => NoticeKind::Complaint,
            MailerEngagementEvent::UNSUBSCRIBE === $event->getName() => NoticeKind::Unsubscribe,
            default => null,
        };

        if (!$kind instanceof NoticeKind) {
            return;
        }

        $recipientId = null === $this->recipientMetadata ? null : $event->getMetadata()[$this->recipientMetadata] ?? null;
        $this->rules->apply($this->notices->fromWebhook($kind, $event->getRecipientEmail(), $event->getId(), \is_string($recipientId) && '' !== $recipientId ? $recipientId : null));
    }

    private function delivery(MailerDeliveryEvent $event): ?NoticeKind
    {
        if (MailerDeliveryEvent::DEFERRED === $event->getName()) {
            return NoticeKind::Soft;
        }

        if (!\in_array($event->getName(), [MailerDeliveryEvent::BOUNCE, MailerDeliveryEvent::DROPPED], true)) {
            return null;
        }

        return match (ProviderBounce::of($event->getPayload(), $event->getReason())) {
            ProviderVerdict::Permanent => NoticeKind::Hard,
            ProviderVerdict::Passing => NoticeKind::Soft,
            ProviderVerdict::Complaint => NoticeKind::Complaint,
            ProviderVerdict::Unsubscribe => NoticeKind::Unsubscribe,
            ProviderVerdict::Automatic => null,
        };
    }
}
