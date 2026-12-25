<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Infrastructure;

use Phil\BounceParser\BounceParser;
use Phil\BounceParser\Webhook\ProviderVerdict;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\RemoteEvent\MailerEventConsumer;
use Phil\NewsletterBundle\Infrastructure\Site\ConfiguredSite;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\ProviderEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Bridge\Mailgun\RemoteEvent\MailgunPayloadConverter;
use Symfony\Component\Mailer\Bridge\Mailomat\RemoteEvent\MailomatPayloadConverter;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerDeliveryEvent;
use Symfony\Component\RemoteEvent\Event\Mailer\MailerEngagementEvent;
use Symfony\Component\RemoteEvent\RemoteEvent;

#[CoversClass(MailerEventConsumer::class)]
#[CoversClass(BounceHandler::class)]
final class RemoteEventTest extends TestCase
{
    public function testAProvidersEventsBounceComplainOrUnsubscribe(): void
    {
        $newsletter = new Newsletter();
        $list = $newsletter->list('news', false);
        $ids = [];

        foreach (['a', 'b', 'c', 'd', 'e', 'f'] as $name) {
            $newsletter->subscriptions->subscribe($list, $name.'@example.com', Newsletter::consent());
            $ids[$name] = $newsletter->subscribers->byEmail(Site::default(), $name.'@example.com')->id ?? '';
        }

        $newsletter->deliveries->create(new Delivery('d1', $ids['a'], null, 't', $newsletter->clock->now()));
        $consumer = $this->consumer($newsletter, 1);

        $consumer->consume($this->delivery(MailerDeliveryEvent::BOUNCE, 'other@example.com', [MessageComposer::METADATA => 'd1']));
        $consumer->consume($this->delivery(MailerDeliveryEvent::DROPPED, 'b@example.com'));
        $consumer->consume($this->delivery(MailerDeliveryEvent::DEFERRED, 'c@example.com', [MessageComposer::METADATA => 42]));
        $consumer->consume($this->delivery(MailerDeliveryEvent::DELIVERED, 'f@example.com'));
        $consumer->consume($this->engagement(MailerEngagementEvent::SPAM, 'd@example.com'));
        $consumer->consume($this->engagement(MailerEngagementEvent::UNSUBSCRIBE, 'e@example.com'));
        $consumer->consume($this->engagement(MailerEngagementEvent::OPEN, 'f@example.com'));
        $consumer->consume(new RemoteEvent(MailerDeliveryEvent::BOUNCE, 'x', []));
        $consumer->consume(new RemoteEvent(MailerEngagementEvent::SPAM, 'x', []));

        $status = static fn (string $name): ?SubscriberStatus => $newsletter->subscribers->get($ids[$name])?->status;
        self::assertSame(
            [SubscriberStatus::Bounced, SubscriberStatus::Bounced, SubscriberStatus::Bounced, SubscriberStatus::Complained, SubscriberStatus::Unsubscribed, SubscriberStatus::Active],
            array_map($status, ['a', 'b', 'c', 'd', 'e', 'f']),
        );
        self::assertInstanceOf(Subscriber::class, $newsletter->subscribers->get($ids['f']));
    }

    /**
     * Only a permanent failure, or one whose type is unknown, says that the address is bad.
     */
    #[DataProviderExternal(ProviderEvents::class, 'failures')]
    public function testTheTypeEachProviderGivesAFailureDecides(RemoteEvent $event, ProviderVerdict $verdict): void
    {
        $newsletter = new Newsletter();
        $newsletter->subscriptions->subscribe($newsletter->list('news', false), ProviderEvents::EMAIL, Newsletter::consent());

        $this->consumer($newsletter)->consume($event);

        $subscriber = $newsletter->subscribers->byEmail(Site::default(), ProviderEvents::EMAIL);
        self::assertSame(match ($verdict) {
            ProviderVerdict::Permanent => [SubscriberStatus::Bounced, 0, true],
            ProviderVerdict::Passing => [SubscriberStatus::Active, 1, false],
            ProviderVerdict::Automatic => [SubscriberStatus::Active, 0, false],
            ProviderVerdict::Complaint => [SubscriberStatus::Complained, 0, true],
            ProviderVerdict::Unsubscribe => [SubscriberStatus::Unsubscribed, 0, false],
        }, [$subscriber?->status, $subscriber?->softBounces, $newsletter->suppressions->isSuppressed(Site::default(), ProviderEvents::EMAIL)]);
    }

    /**
     * Four causes, four reasons: whoever answers the person can say why they get nothing.
     */
    public function testTheReasonOfASuppressionTellsItsCause(): void
    {
        $mailgun = static fn (int $code, string $reason, string $severity = 'permanent', string $id = 'm'): RemoteEvent => new MailgunPayloadConverter()->convert(['event' => 'failed', 'id' => $id, 'severity' => $severity, 'timestamp' => 1793896434.5, 'recipient' => ProviderEvents::EMAIL, 'reason' => $reason, 'delivery-status' => ['code' => $code, 'message' => '']]);

        foreach ([
            [SuppressionReason::Bounced, [$mailgun(550, 'bounce')]],
            [SuppressionReason::SuppressedByProvider, [$mailgun(605, 'suppress-bounce')]],
            [SuppressionReason::Complained, [$mailgun(607, 'suppress-complaint')]],
            [SuppressionReason::SoftBounces, [$mailgun(452, 'generic', 'temporary', 'm1'), $mailgun(452, 'generic', 'temporary', 'm2')]],
            [null, [$mailgun(606, 'suppress-unsubscribe')]],
        ] as [$reason, $events]) {
            $newsletter = new Newsletter();
            $newsletter->subscriptions->subscribe($newsletter->list('news', false), ProviderEvents::EMAIL, Newsletter::consent());

            foreach ($events as $event) {
                $this->consumer($newsletter, 2)->consume($event);
            }

            self::assertSame($reason, $newsletter->suppressions->reason(Site::default(), ProviderEvents::EMAIL));
        }
    }

    public function testADelayReportedAgainCountsOnceWhenTheEventNamesNoDelivery(): void
    {
        $newsletter = new Newsletter();
        $newsletter->subscriptions->subscribe($newsletter->list('news', false), ProviderEvents::EMAIL, Newsletter::consent());

        foreach (range(1, 3) as $time) {
            $this->consumer($newsletter)->consume($this->delivery(MailerDeliveryEvent::DEFERRED, ProviderEvents::EMAIL));
            $this->consumer($newsletter)->consume(new MailomatPayloadConverter()->convert(['eventType' => 'failure_tmp', 'id' => 'event-'.$time, 'messageUuid' => 'm', 'occurredAt' => '2026-02-26T13:20:54+00:00', 'recipient' => ProviderEvents::EMAIL]));
            self::assertSame(2, $newsletter->subscribers->byEmail(Site::default(), ProviderEvents::EMAIL)?->softBounces, 'One for each message, at notice '.$time.'.');
        }

        self::assertSame(SubscriberStatus::Active, $newsletter->subscribers->byEmail(Site::default(), ProviderEvents::EMAIL)?->status);
    }

    private function consumer(Newsletter $newsletter, int $threshold = 3): MailerEventConsumer
    {
        return new MailerEventConsumer(new BounceHandler(new BounceParser(), $newsletter->subscribers, $newsletter->deliveries, $newsletter->suppressions, $newsletter->subscriptions, new ConfiguredSite(), $newsletter->clock, softBounceThreshold: $threshold));
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function delivery(string $name, string $email, array $metadata = []): MailerDeliveryEvent
    {
        $event = new MailerDeliveryEvent($name, 'id', []);
        $event->setRecipientEmail($email);
        $event->setMetadata($metadata);

        return $event;
    }

    private function engagement(string $name, string $email): MailerEngagementEvent
    {
        $event = new MailerEngagementEvent($name, 'id', []);
        $event->setRecipientEmail($email);

        return $event;
    }
}
