<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application;

use Phil\CouponsBundle\Application\Contract\CouponSender;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Contract\CouponDeliveries;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponNotSent;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;

/**
 * Hands one code to each person of a list — the members of a club, the volunteers of an event — and sends it to them:
 * a campaign, named once. Each person's code is kept under the campaign's name, and so is whether it was sent: a campaign
 * sent again, after a failure for instance, draws only the missing codes and sends only those not sent yet. A process
 * that stops between the two sends that one code again.
 *
 * A campaign draws no more codes than a batch of its format may hold, so that a code cannot be found by trying its
 * neighbours.
 */
final readonly class Distributions
{
    private const string CAMPAIGN = '/^[a-z0-9][a-z0-9._-]{0,63}$/D';

    // The identifiers phil/notifications-bundle takes, within the 128 bytes of a coupon's customer.
    private const string RECIPIENT = '/^[A-Za-z0-9][A-Za-z0-9_.:\-]{0,127}$/D';

    public function __construct(
        private CouponStore $store,
        private Batches $batches,
        private CouponSender $sender,
        private CouponDeliveries $deliveries,
    ) {
    }

    /**
     * @param string        $campaign   the campaign's name: lowercase letters, digits, `.`, `_` and `-`, up to 64
     * @param array<string> $recipients the stable identifiers of the people, each handed one code; a repeated one once
     * @param Terms         $terms      the limits of every code, one use by default
     * @param bool          $personal   whether each code serves only the person it was sent to
     * @param bool          $resend     whether to send again the codes already sent
     *
     * @return list<Coupon> the coupons sent by this call, one per person, in the order of the list
     *
     * @throws InvalidCoupon when the campaign's name, the offer, a recipient or the size of the list cannot be
     * @throws CouponNotSent when a code cannot be sent; the codes sent before it stay sent
     */
    public function distribute(string $campaign, string $offer, array $recipients, Terms $terms = new Terms(1), CodeFormat $format = new CodeFormat(), bool $personal = true, bool $resend = false): array
    {
        if (1 !== preg_match(self::CAMPAIGN, $campaign)) {
            throw InvalidCoupon::because('A campaign is named by 1 to 64 lowercase letters, digits, ".", "_" and "-".');
        }

        if (!$this->store->offer($offer) instanceof Offer) {
            throw InvalidCoupon::because(\sprintf('No offer is named %s.', $offer));
        }

        $recipients = array_unique($recipients);
        $limit = min(Batches::MAX_BATCH, $format->batchLimit());

        if ([] === $recipients || \count($recipients) > $limit) {
            throw InvalidCoupon::because(\sprintf('A campaign of this format reaches 1 to %d people; %d does not fit.', $limit, \count($recipients)));
        }

        foreach ($recipients as $recipient) {
            if (1 !== preg_match(self::RECIPIENT, $recipient)) {
                throw InvalidCoupon::because('A recipient is named by 1 to 128 letters, digits, "_", ".", ":" and "-", starting with a letter or a digit.');
            }
        }

        $coupons = [];

        foreach ($recipients as $recipient) {
            // Hashed, so that the source holds any identifier within its 160 bytes.
            $source = 'send:'.$campaign.':'.hash('sha256', $recipient);
            $coupon = $this->store->findBySource($source)
                ?? $this->batches->generate($offer, 1, $format, $personal ? $terms->forCustomer($recipient) : $terms, $source)[0];

            if (!$resend && $this->deliveries->wasSent($coupon->code)) {
                continue;
            }

            $this->sender->send($coupon, $recipient);
            $this->deliveries->recordSent($coupon->code);
            $coupons[] = $coupon;
        }

        return $coupons;
    }
}
