<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Subscription;

use DateInterval;
use DateTimeImmutable;
use Override;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\StableIdentifier;
use Phil\Ddd\Exception\InvalidValue;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;

/**
 * Leaves the months of a pledge to phil/commerce-subscription-bundle: its sweep orders each month, its retries follow a
 * failed payment. Each pledge has an offer of its own at the amount given, in a family of its own and withdrawn from
 * sale, so that nobody subscribes to it or changes tier to it; its subscription starts with the month already paid.
 *
 * The pledge of a guest, or of a customer whose identifier is an e-mail address, stays with the application: a
 * subscription belongs to a stable identifier. Like the services of that bundle, this one commits nothing.
 */
final readonly class SubscriptionBilling implements PledgeBilling
{
    private const string OFFER_PREFIX = 'donation-';

    /**
     * @param bool $opens whether new pledges are taken; those billed already stay so
     */
    public function __construct(
        private OfferRepository $offers,
        private SubscriptionRepository $subscriptions,
        private Subscriptions $service,
        private FundRepository $funds,
        private string $taxCategory,
        private bool $opens = true,
    ) {
    }

    /**
     * The pledge the offer was made for, or null when it is the offer of something else.
     */
    public static function pledgeOf(string $offerCode): ?string
    {
        $id = str_starts_with($offerCode, self::OFFER_PREFIX) ? substr($offerCode, \strlen(self::OFFER_PREFIX)) : '';

        return 1 === preg_match(Pledge::ID_PATTERN, $id) ? $id : null;
    }

    #[Override]
    public function open(Pledge $pledge, ?string $label = null): ?string
    {
        if (null === $pledge->customer) {
            return null;
        }

        try {
            $donor = StableIdentifier::of($pledge->customer, 'donor');
        } catch (InvalidValue) {
            return null;
        }

        $current = null === $pledge->subscription() ? null : $this->subscriptions->find($pledge->subscription());

        if ($current instanceof Subscription && SubscriptionState::Ended !== $current->state()) {
            if (!$current->cancelsAtPeriodEnd()) {
                return $current->id;
            }

            // Paused and resumed within the month already paid: the same subscription goes on. It counts its months in UTC
            // and the pledge in its own time zone: the two dates may be a day and an hour apart, never two days.
            $end = $current->periodEnd();
            $apart = new DateInterval('P2D');

            if ($end > $pledge->nextDueAt()->sub($apart) && $end < $pledge->nextDueAt()->add($apart)) {
                $this->service->resume($current);

                return $current->id;
            }
        }

        if (!$this->opens) {
            return null;
        }

        [$from, $months] = $pledge->anchor();
        $subscription = Subscription::fromGift($this->offerFor($pledge, $label), $donor, $donor->value, $months, $pledge->amount, $from);
        $this->subscriptions->add($subscription);

        return $subscription->id;
    }

    #[Override]
    public function close(Pledge $pledge, DateTimeImmutable $at): void
    {
        $subscription = null === $pledge->subscription() ? null : $this->subscriptions->find($pledge->subscription());

        if ($subscription instanceof Subscription && SubscriptionState::Ended !== $subscription->state() && !$subscription->cancelsAtPeriodEnd()) {
            $this->service->cancel($subscription, $at);
        }
    }

    private function offerFor(Pledge $pledge, ?string $label): Offer
    {
        $code = self::OFFER_PREFIX.$pledge->id;
        $offer = $this->offers->find($code);

        if ($offer instanceof Offer) {
            return $offer;
        }

        // Each month's order shows this name to the donor.
        $name = $label ?? $this->funds->find($pledge->fund)->title ?? $pledge->fund;
        $offer = Offer::create($code, $code, 0, mb_substr($name, 0, 255), $pledge->amount, BillingPeriod::of(BillingUnit::Month), 0, $this->taxCategory);
        $offer->withdraw();

        $this->offers->add($offer);

        return $offer;
    }
}
