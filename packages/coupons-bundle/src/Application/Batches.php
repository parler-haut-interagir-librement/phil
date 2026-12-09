<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Application;

use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Psr\Clock\ClockInterface;
use Random\Randomizer;

/**
 * Generates codes in batches, for a partner, a mailing or a print run: each code is drawn at random in its format, and
 * drawn again when it collides with a code already kept, archived or not, or with another of the batch.
 *
 * A batch holds 1 to 10 000 codes, and never more than a hundredth of the codes its format allows, so that a code
 * cannot be found by trying its neighbours.
 */
final readonly class Batches
{
    public const int MAX_BATCH = 10_000;

    private const int DRAWS = 10;

    public function __construct(
        private CouponStore $store,
        private ClockInterface $clock,
        private Randomizer $randomizer = new Randomizer(),
    ) {
    }

    /**
     * @param int $count how many codes, 1 to 10 000
     *
     * @return list<Coupon> the coupons added, in the order they were drawn
     *
     * @throws InvalidCoupon when the offer is unknown, when the count does not fit, or when ten draws in a row collide
     */
    public function generate(string $offer, int $count, CodeFormat $format = new CodeFormat(), Terms $terms = new Terms(), ?string $source = null): array
    {
        if (!$this->store->offer($offer) instanceof Offer) {
            throw InvalidCoupon::because(\sprintf('No offer is named %s.', $offer));
        }

        if ($count < 1 || $count > min(self::MAX_BATCH, $format->batchLimit())) {
            throw InvalidCoupon::because(\sprintf('A batch of this format holds 1 to %d codes; %d does not fit.', min(self::MAX_BATCH, $format->batchLimit()), $count));
        }

        $now = $this->clock->now();
        $coupons = [];

        for ($drawn = 0; $drawn < $count; ++$drawn) {
            $coupon = new Coupon($this->draw($format), $offer, $terms, $now, $source);
            $this->store->add($coupon);
            $coupons[] = $coupon;
        }

        return $coupons;
    }

    private function draw(CodeFormat $format): Code
    {
        for ($draw = 0; $draw < self::DRAWS; ++$draw) {
            $code = $format->generate($this->randomizer);

            if (!$this->store->find($code) instanceof Coupon) {
                return $code;
            }
        }

        throw InvalidCoupon::because(\sprintf('%d codes drawn in a row were taken: the format allows too few codes.', self::DRAWS));
    }
}
