<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Handler;

use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Content\ContentRenderer;
use Phil\NewsletterBundle\Application\Content\RenderedMessage;
use Phil\NewsletterBundle\Application\Contract\SendThrottle;
use Phil\NewsletterBundle\Application\Exception\MailNotSent;
use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\NewsletterUrls;
use Phil\NewsletterBundle\Application\Sending\AuthenticationWarning;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\Sending\StayMessage;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Application\SignedLinks;
use Phil\NewsletterBundle\Application\Tracking\ClickTracker;
use Phil\NewsletterBundle\Domain\Contract\CampaignRepository;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Contract\SuppressionRepository;
use Phil\NewsletterBundle\Domain\Contract\TemplateRepository;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\ClickTracking;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\SenderIdentity;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Throwable;

/**
 * Sends one queued message, at its time. The message of a paused send run is held, left queued until an operator
 * resumes the run, and the message of a cancelled run is skipped. The subscriber is checked again first: one who left
 * the list, paused, bounced or complained since the message was queued is skipped. Outside the profile's send window,
 * or past its pace for the recipient's domain or its daily ceiling, the message is sent again later with a delay. A
 * transport past the limit of its own rate limiter — the provider account's ceiling, `rate_limiter` of a Mailer
 * transport — sends the message again once the limiter allows it, with neither a failure counted nor the delivery
 * changed: the circuit breaker of the send run never reads it as a refusal. A transport failure leaves the delivery to
 * retry and is thrown as `MailNotSent`, which does not name the address, for Messenger's retries. What became of the message is counted in its send run.
 *
 * Every message of a send run takes the layout the run keeps, whatever became of the template of its campaign. While the
 * transport is asked, the subscriber may leave, pause, be forgotten, or their bounce arrive: only what the message
 * changes is written afterwards.
 *
 * The message that asks an inactive subscriber to stay goes out with the profile of their first list; it is skipped when
 * they were asked already, or did something since it was queued.
 *
 * A sender profile that does not say who sends stops the message with `SenderNotIdentified`, its delivery left queued.
 *
 * The delivery is claimed before anything else — `sending` until it is saved again —, so that of two workers handed
 * the same message, by a redelivery or a duplicate, only one sends it and counts it. One whose worker stopped meanwhile
 * is closed by `SendRuns::closeInterrupted()`.
 *
 * The email goes through Symfony Mailer's transports, never `MailerInterface`: with `SendEmailMessage` routed to a
 * Messenger transport, the address and the signed unsubscription link would wait in a second queue, and a refusal
 * would be seen there rather than by this handler.
 */
#[AsMessageHandler]
final readonly class SendDeliveryHandler
{
    public function __construct(
        private DeliveryRepository $deliveries,
        private SubscriberRepository $subscribers,
        private CampaignRepository $campaigns,
        private MailingListRepository $lists,
        private TemplateRepository $templates,
        private SuppressionRepository $suppressions,
        private SenderProfiles $profiles,
        private SendThrottle $throttle,
        private ContentRenderer $renderer,
        private MessageComposer $composer,
        private ClickTracker $clicks,
        private SignedLinks $links,
        private NewsletterUrls $urls,
        private TransportInterface $transport,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private ?SendRuns $runs = null,
        private ?AuthenticationWarning $authentication = null,
        private ?StayMessage $stay = null,
    ) {
    }

    public function __invoke(SendDelivery $message): void
    {
        $delivery = $this->deliveries->get($message->deliveryId);

        if (!$delivery instanceof Delivery || !$delivery->isPending()) {
            return;
        }

        $run = null === $delivery->runId ? null : $this->runs?->find($delivery->runId);

        if (SendRunStatus::Paused === $run?->status || !$this->deliveries->claim($delivery->id, $this->clock->now())) {
            return;
        }

        try {
            $this->send($delivery, $run);
        } catch (Throwable $throwable) {
            // A delivery left queued or failed gives its claim back, for Messenger's retry or a resumed run.
            if ($delivery->isPending()) {
                $this->deliveries->save($delivery);
            }

            throw $throwable;
        }
    }

    private function send(Delivery $delivery, ?SendRun $run): void
    {
        $now = $this->clock->now();
        $subscriber = $this->subscribers->get($delivery->subscriberId);
        $campaign = null === $delivery->campaignId ? null : $this->campaigns->get($delivery->campaignId);
        $list = $campaign instanceof Campaign ? $this->lists->get($campaign->listId) : null;

        if (SendRunStatus::Cancelled === $run?->status || !$subscriber instanceof Subscriber || !$this->mayReceive($subscriber, $campaign, $list, $now)) {
            $this->skip($delivery);

            return;
        }

        $asks = Inactivity::asks($delivery);
        $kept = [];

        if ($asks) {
            $kept = $this->stay?->lists($delivery, $subscriber) ?? [];

            if ([] === $kept) {
                $this->skip($delivery);

                return;
            }
        }

        $from = $asks ? array_first($kept) : $list;
        $profile = $this->profiles->get($run->senderProfile ?? $campaign->senderProfile ?? $from?->senderProfile);
        $sender = $profile->identified();

        if (!$profile->window->contains($now)) {
            $this->later($delivery, $profile->window->next($now)->getTimestamp() - $now->getTimestamp());

            return;
        }

        $wait = $this->throttle->wait($profile, substr((string) strrchr($subscriber->email, '@'), 1));

        if ($wait > 0) {
            $this->later($delivery, $wait);

            return;
        }

        $unsubscribe = $this->urls->to(NewsletterUrls::UNSUBSCRIBE, $this->links->sign(LinkPurpose::Unsubscribe, $subscriber->id, $list->id ?? ''), $subscriber->site);
        $rendered = $this->render($delivery, $subscriber, $campaign, $list, $unsubscribe, $sender, $kept);

        if (!$rendered instanceof RenderedMessage) {
            $this->skip($delivery);

            return;
        }

        if (null === $delivery->campaignId) {
            $this->authentication?->warn($profile);
        }

        try {
            $this->transport->send($this->composer->compose($delivery->id, $subscriber, $profile, $rendered, $unsubscribe, $list, $campaign instanceof Campaign));
        } catch (RateLimitExceededException $rateLimitExceeded) {
            $this->later($delivery, $this->secondsUntil($rateLimitExceeded->getRetryAfter()));

            return;
        } catch (TransportExceptionInterface $transportException) {
            $delivery->failed();
            $this->runs?->record($delivery->runId, SendRunCounter::Failed);

            throw MailNotSent::because($delivery->id, $transportException);
        } catch (MimeException $mimeException) {
            throw MailNotSent::because($delivery->id, $mimeException);
        }

        $sentAt = $this->clock->now();
        $delivery->sent($sentAt);
        $this->deliveries->save($delivery);
        $this->runs?->record($delivery->runId, SendRunCounter::Sent);
        $this->subscribers->messageAccepted($subscriber->id, $sentAt);

        if ($asks) {
            $this->subscribers->markAskedToStay($subscriber->id, $sentAt);
        }
    }

    private function mayReceive(Subscriber $subscriber, ?Campaign $campaign, ?MailingList $list, DateTimeImmutable $now): bool
    {
        if (!$subscriber->canReceive($now) || $this->suppressions->isSuppressed($subscriber->site, $subscriber->emailKey())) {
            return false;
        }

        if (!$campaign instanceof Campaign) {
            return true;
        }

        $membership = $list instanceof MailingList ? $this->subscribers->membership($subscriber->id, $list->id) : null;

        return CampaignStatus::Cancelled !== $campaign->status && $membership instanceof Membership && $membership->isActive();
    }

    /**
     * @param list<MailingList> $kept the lists an inactive subscriber is asked to keep; none for another message
     */
    private function render(Delivery $delivery, Subscriber $subscriber, ?Campaign $campaign, ?MailingList $list, string $unsubscribe, SenderIdentity $sender, array $kept): ?RenderedMessage
    {
        $context = [
            'list_name' => $list->name ?? '',
            'site' => $subscriber->site->key,
            'unsubscribe_url' => $unsubscribe,
            'preferences_url' => $this->urls->to(NewsletterUrls::PREFERENCES, $this->links->sign(LinkPurpose::Preferences, $subscriber->id, '', 31_536_000), $subscriber->site),
        ];

        if ($campaign instanceof Campaign) {
            $track = ClickTracking::Off === $campaign->clickTracking ? null : fn (string $url): string => $this->urls->to(NewsletterUrls::CLICK, $this->clicks->token($campaign, $url, $delivery), $subscriber->site);

            return $this->renderer->campaign($campaign->subject, $campaign->preheader, $campaign->body, $this->layout($campaign, $delivery->runId), $context, $track, $sender);
        }

        if ($this->stay instanceof StayMessage && [] !== $kept) {
            return $this->stay->render($subscriber, $kept, $context, $sender);
        }

        $template = null === $delivery->template ? null : $this->templates->find($subscriber->site, $delivery->template);

        return $template instanceof Template ? $this->renderer->template($template, $context, $sender) : null;
    }

    /**
     * The template as the send run keeps it, else as it stands; `null` for the house layout.
     */
    private function layout(Campaign $campaign, ?string $runId): ?Template
    {
        if (null === $campaign->template) {
            return null;
        }

        $kept = null === $runId ? null : $this->runs?->layoutSource($runId);

        return match ($kept) {
            null => $this->templates->find($campaign->site, $campaign->template),
            '' => null,
            default => new Template($campaign->template, $campaign->site, '', $kept, $this->clock->now()),
        };
    }

    private function skip(Delivery $delivery): void
    {
        $delivery->skipped();
        $this->deliveries->save($delivery);
        $this->runs?->record($delivery->runId, SendRunCounter::Skipped);
    }

    /**
     * The whole seconds from now until a moment, rounded up: never a moment before the limiter allows another message.
     */
    private function secondsUntil(DateTimeImmutable $moment): int
    {
        return (int) ceil((float) $moment->format('U.u') - (float) $this->clock->now()->format('U.u'));
    }

    private function later(Delivery $delivery, int $seconds): void
    {
        $this->deliveries->save($delivery);
        $this->bus->dispatch(new SendDelivery($delivery->id), [new DelayStamp(max(1, $seconds) * 1000)]);
    }
}
