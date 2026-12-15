<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Application;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Application\Contract\PriceIncreaseRepository;
use Phil\CommerceSubscriptionBundle\Domain\Exception\SubscriptionRefused;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Raises the price of an offer without raising it on its subscribers unawares.
 *
 * The offer is repriced at once, for whoever subscribes from then on. Each subscription renewing at it keeps the
 * price it paid: for good, with `spareCurrentSubscribers()`, or, with `announce()`, until its subscriber is told and
 * the increase applies to them. The application sends each notice — `awaitingNotice()` lists who is owed one,
 * `noticeFor()` says what it tells — and reports it sent with `noticeSent()`. From then on the subscriber may refuse
 * the increase, which cancels the subscription at the end of its paid period, until `$refusalDays` after it applies.
 *
 * The defaults follow section 11.2 of Québec's Consumer Protection Act: a written notice at least 30 and at most
 * 90 days before the change, and 30 days after it to refuse it. Each shop checks the law where it sells.
 */
final readonly class PriceIncreases
{
    public function __construct(
        private OfferRepository $offers,
        private PriceIncreaseRepository $subscriptions,
        private int $minimumNoticeDays = 30,
        private int $maximumNoticeDays = 90,
        private int $refusalDays = 30,
        private ?FeatureAccess $access = null,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
        if ($minimumNoticeDays < 0 || $maximumNoticeDays < $minimumNoticeDays || $refusalDays < 0) {
            throw InvalidValue::because('A price notice comes 0 days or more before the increase, at most as many days as its maximum, and its refusal lasts 0 days or more.');
        }
    }

    /**
     * Raises the price of the offer for new subscribers at once, and for its current subscribers from `$effectiveAt`,
     * which falls between the minimum and the maximum notice from `$at` — each of them later, when told late.
     *
     * @return int how many subscribers are owed a notice
     */
    public function announce(string $offerCode, Money $price, DateTimeImmutable $effectiveAt, DateTimeImmutable $at): int
    {
        if ($effectiveAt < $at->modify(\sprintf('+%d days', $this->minimumNoticeDays)) || $effectiveAt > $at->modify(\sprintf('+%d days', $this->maximumNoticeDays))) {
            throw InvalidValue::because(\sprintf('A price increase takes effect %d to %d days after it is announced.', $this->minimumNoticeDays, $this->maximumNoticeDays));
        }

        return $this->raise($offerCode, $price, $effectiveAt);
    }

    /**
     * Raises the price of the offer for new subscribers only: each current subscriber keeps the price they pay, for
     * good, and is owed no notice.
     */
    public function spareCurrentSubscribers(string $offerCode, Money $price): void
    {
        $this->raise($offerCode, $price, null);
    }

    /**
     * @return list<Subscription> the subscriptions whose subscriber is still to be told of an increase; at most `$limit`
     */
    public function awaitingNotice(?int $limit = null): array
    {
        return $this->subscriptions->awaitingPriceNotice($limit);
    }

    /**
     * What the notice tells the subscriber if sent at `$at`.
     */
    public function noticeFor(Subscription $subscription, DateTimeImmutable $at): PriceNotice
    {
        if (!$subscription->awaitsPriceNotice()) {
            throw SubscriptionRefused::noPriceNoticeOwed($subscription->id);
        }

        // A notice is owed only while a price is kept: neither is null here.
        /** @var DateTimeImmutable $increaseAt */
        $increaseAt = $subscription->priceIncreaseAt();
        /** @var Money $kept */
        $kept = $subscription->keptPrice();

        $offer = $this->offer($subscription->renewalOfferCode());
        $risesAt = max($increaseAt, $at->modify(\sprintf('+%d days', $this->minimumNoticeDays)));

        return new PriceNotice($subscription->id, $subscription->subscriber, $subscription->payer(), $offer->code, $kept, $offer->price, $risesAt, $risesAt->modify(\sprintf('+%d days', $this->refusalDays)));
    }

    /**
     * The notice was sent to the subscriber at `$at`.
     */
    public function noticeSent(Subscription $subscription, DateTimeImmutable $at): void
    {
        $subscription->priceNoticeSent($at, $this->minimumNoticeDays);
    }

    /**
     * The subscriber refuses the increase they were told of: the subscription is cancelled at the end of its paid
     * period, without charge, and is never renewed at the new price unless resumed. A subscription past due ends at
     * once, as `Subscriptions::cancel()` ends it, and the event dispatcher, when given, is told by a `SubscriptionEnded`.
     */
    public function refuse(Subscription $subscription, DateTimeImmutable $at): void
    {
        if (!$subscription->mayRefusePriceIncrease($at, $this->refusalDays)) {
            throw SubscriptionRefused::priceIncreaseNotRefusable($subscription->id);
        }

        $before = SubscriptionFacts::before($subscription);
        $subscription->cancel($at);
        $this->access?->forget($subscription->subscriber);

        foreach ($before->since($subscription, $at) as $event) {
            $this->dispatcher?->dispatch($event);
        }
    }

    private function raise(string $offerCode, Money $price, ?DateTimeImmutable $effectiveAt): int
    {
        $offer = $this->offer($offerCode);

        if (!$price->currency->equals($offer->price->currency) || !$price->isGreaterThan($offer->price)) {
            throw InvalidValue::because(\sprintf('A price increase of the offer "%s" is a higher price in %s; a lower one is set with Offer::reprice().', $offerCode, $offer->price->currency->code));
        }

        $owed = 0;

        foreach ($this->subscriptions->renewingAt($offerCode) as $subscription) {
            if ($subscription->keepPrice($offer, $effectiveAt)) {
                ++$owed;
            }
        }

        $offer->reprice($price);

        return $owed;
    }

    private function offer(string $code): Offer
    {
        return $this->offers->find($code) ?? throw SubscriptionRefused::unknownOffer($code);
    }
}
