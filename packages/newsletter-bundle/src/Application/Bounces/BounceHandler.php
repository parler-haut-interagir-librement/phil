<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Bounces;

use Phil\BounceParser\BounceAction;
use Phil\BounceParser\BounceKind;
use Phil\BounceParser\BounceParser;
use Phil\BounceParser\BounceReport;
use Phil\BounceParser\Recipient;
use Phil\BounceParser\Verp;
use Phil\NewsletterBundle\Application\Contract\CurrentSite;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Contract\SuppressionRepository;
use Phil\NewsletterBundle\Domain\Enum\AudienceEventType;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * What a bounce does to the subscriber it is about, whether it came back to the bounce mailbox — read by
 * `phil/bounce-parser`: delivery status notifications, abuse reports, bounces written as text, automatic replies —
 * or from a provider's webhook.
 *
 * A message of the mailbox changes a subscriber only when it names, by a VERP tag signed under the bundle's key, a
 * delivery the bundle sent: the address a report names is written by whoever sends it, and anyone can mail the bounce
 * mailbox. The tag is read from the address that received the report, else from the return path of the message it
 * returns. A recognised report that names no such delivery, or that the parser leaves to review, changes nothing and is
 * left for an operator to review; a message the parser does not recognise is ignored. A provider's event, posted through its signed webhook, finds the delivery by the metadata of
 * the message, else the subscriber by the address on the current site.
 *
 * A report whose recipients had different results — delivered to one, refused for another — counts for what it says of
 * the subscriber of the delivery, never for its worst result; it is left to review when it does not tell which is theirs.
 *
 * A hard bounce or a complaint suppresses the address; soft bounces are counted, those of one message once,
 * and the address is suppressed at the threshold; a request to leave unsubscribes; anything else changes nothing. The bounce or complaint of a delivery is
 * counted once in its send run, for the run's circuit breaker.
 */
final readonly class BounceHandler
{
    /**
     * @param list<string> $previousVerpKeys the keys `$verpKey` replaced, whose return paths are still in the messages sent
     */
    public function __construct(
        private BounceParser $parser,
        private SubscriberRepository $subscribers,
        private DeliveryRepository $deliveries,
        private SuppressionRepository $suppressions,
        private Subscriptions $subscriptions,
        private CurrentSite $site,
        private ClockInterface $clock,
        private ?Verp $verp = null,
        #[SensitiveParameter]
        private string $verpKey = '',
        private int $softBounceThreshold = 3,
        private ?SendRuns $runs = null,
        #[SensitiveParameter]
        private array $previousVerpKeys = [],
    ) {
    }

    /**
     * @return list<BounceOutcome> what the message did to the subscriber its delivery names
     */
    public function handleMessage(string $raw): array
    {
        $report = $this->parser->parse($raw);
        $kind = match ($report->action) {
            BounceAction::Suppress, BounceAction::CountHard => BounceKind::Complaint === $report->kind ? BounceKind::Complaint : BounceKind::Hard,
            BounceAction::CountSoft => BounceKind::Soft,
            BounceAction::Unsubscribe => BounceKind::Feedback,
            BounceAction::Ignore, BounceAction::Review => null,
        };

        // A message the parser does not recognise — mail anyone sends to the address — is not worth an operator's look.
        if (BounceAction::Ignore === $report->action || !$report->isRecognised()) {
            return [BounceOutcome::Ignored];
        }

        $delivery = null === $kind ? null : $this->signedDelivery($report);

        if (null === $kind || !$delivery instanceof Delivery) {
            return [BounceOutcome::Review];
        }

        $subscriber = $this->subscribers->get($delivery->subscriberId);

        if ($subscriber instanceof Subscriber && $this->recipientsDiffer($report)) {
            return [$this->applyOwnResult($report, $subscriber, $delivery)];
        }

        return [$this->apply($kind, $subscriber, $delivery, null, false)];
    }

    /**
     * A provider's event: `Hard`, `Soft`, `Complaint`, or `Feedback` for a request to leave.
     *
     * @param ?string $eventId    the provider's identifier of the message, else of the event: it tells a notice received again
     *                            when the delivery is unknown
     * @param bool    $suppressed whether the provider did not send, the address being on its own suppression list: a hard
     *                            bounce whose reason is told apart
     */
    public function handleEvent(BounceKind $kind, string $email, ?string $deliveryId, ?string $eventId = null, bool $suppressed = false): BounceOutcome
    {
        $delivery = null === $deliveryId ? null : $this->deliveries->get($deliveryId);
        $subscriber = $delivery instanceof Delivery ? $this->subscribers->get($delivery->subscriberId) : $this->subscribers->byEmail($this->site->site(), Subscriber::keyOf($email));

        return $this->apply($kind, $subscriber, $delivery, $eventId, $suppressed);
    }

    /**
     * The delivery named by the signed tag of the address the report came to, else of the returned message's return
     * path — the envelope sender an abuse report keeps.
     */
    private function signedDelivery(BounceReport $report): ?Delivery
    {
        if (!$this->verp instanceof Verp) {
            return null;
        }

        $returnPath = $report->original?->header('Return-Path');
        $tag = $report->verpTag ?? (null === $returnPath ? null : $this->verp->decode($returnPath));

        foreach ([$this->verpKey, ...$this->previousVerpKeys] as $key) {
            $deliveryId = $this->verp->decodeSigned($tag, $key);

            if (null !== $deliveryId) {
                return $this->deliveries->get($deliveryId);
            }
        }

        return null;
    }

    private function recipientsDiffer(BounceReport $report): bool
    {
        return \count($this->kindsOf($report->recipients)) > 1;
    }

    private function applyOwnResult(BounceReport $report, Subscriber $subscriber, Delivery $delivery): BounceOutcome
    {
        $own = $this->kindsOf(array_filter(
            $report->recipients,
            static fn (Recipient $recipient): bool => \in_array($subscriber->emailKey(), [Subscriber::keyOf($recipient->address), Subscriber::keyOf($recipient->originalRecipient ?? '')], true),
        ));

        if ([BounceKind::Delivered] === $own) {
            return BounceOutcome::Ignored;
        }

        // A rule reads the whole message: it does not say which recipient it decided for.
        if (1 !== \count($own) || null !== $report->rule) {
            return BounceOutcome::Review;
        }

        return $this->apply($own[0], $subscriber, $delivery, null, false);
    }

    /**
     * @param array<Recipient> $recipients
     *
     * @return list<BounceKind> each kind once
     */
    private function kindsOf(array $recipients): array
    {
        $kinds = [];

        foreach ($recipients as $recipient) {
            $kinds[$recipient->kind->value] = $recipient->kind;
        }

        return array_values($kinds);
    }

    private function apply(BounceKind $kind, ?Subscriber $subscriber, ?Delivery $delivery, ?string $eventId, bool $suppressed): BounceOutcome
    {
        if (BounceKind::Soft === $kind && $subscriber instanceof Subscriber) {
            $outcome = $this->countSoft($subscriber, $delivery, $eventId);

            if (BounceOutcome::Bounced !== $outcome) {
                return $outcome;
            }

            // The store counted: the subscriber read before has the old count.
            $subscriber = $this->subscribers->get($subscriber->id);
        }

        if (!$subscriber instanceof Subscriber) {
            return BounceOutcome::Ignored;
        }

        $now = $this->clock->now();

        if (BounceKind::Feedback === $kind) {
            return $this->subscriptions->leave($subscriber->id) ? BounceOutcome::Unsubscribed : BounceOutcome::Ignored;
        }

        $outcome = match ($kind) {
            BounceKind::Complaint => BounceOutcome::Complained,
            BounceKind::Hard, BounceKind::Soft => BounceOutcome::Bounced,
            default => BounceOutcome::Ignored,
        };

        if (BounceOutcome::Ignored === $outcome) {
            return $outcome;
        }

        if (BounceOutcome::Complained === $outcome) {
            $subscriber->complained();
        } else {
            $subscriber->bounced();
        }

        $this->subscribers->saveSuppressed($subscriber);

        if ($delivery instanceof Delivery && DeliveryStatus::Bounced !== $delivery->status) {
            $delivery->bounced();
            $this->deliveries->save($delivery);
            $this->runs?->record($delivery->runId, BounceOutcome::Complained === $outcome ? SendRunCounter::Complained : SendRunCounter::Bounced);
        }

        $this->suppressions->suppress($subscriber->site, $subscriber->emailKey(), match (true) {
            SubscriberStatus::Complained === $subscriber->status => SuppressionReason::Complained,
            BounceKind::Soft === $kind => SuppressionReason::SoftBounces,
            $suppressed => SuppressionReason::SuppressedByProvider,
            default => SuppressionReason::Bounced,
        });
        $this->subscriptions->announce(BounceOutcome::Complained === $outcome ? AudienceEventType::Complained : AudienceEventType::Bounced, $subscriber, null, $now);

        return $outcome;
    }

    /**
     * A server that refuses a message for now is asked again, and each refusal may give a notice: they count once.
     */
    private function countSoft(Subscriber $subscriber, ?Delivery $delivery, ?string $eventId): BounceOutcome
    {
        $notice = match (true) {
            $delivery instanceof Delivery => 'delivery:'.$delivery->id,
            \in_array($eventId, [null, ''], true) => null,
            default => 'event:'.$eventId,
        };
        $count = $this->subscribers->countSoftBounce($subscriber->id, $notice);

        return match (true) {
            null === $count => BounceOutcome::Ignored,
            $count >= $this->softBounceThreshold => BounceOutcome::Bounced,
            default => BounceOutcome::Counted,
        };
    }
}
