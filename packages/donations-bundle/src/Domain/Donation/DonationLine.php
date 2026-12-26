<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Donation;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Domain\Fund\Fund;

/**
 * What a commerce line of type `donation` gives to, read from its sellable identifier: `<fund>:one_time`,
 * `<fund>:monthly` for the first gift of a pledge, and `<fund>:monthly:<pledge>` for each later charge of that pledge.
 * The amount is not part of it: the donor chooses it as the line's `amount` option.
 */
final readonly class DonationLine
{
    /** The sellable type of a gift. */
    public const string TYPE = 'donation';

    /** The sellable type of a tip to the platform, its identifier the fund's. */
    public const string TIP_TYPE = 'donation_tip';

    private function __construct(
        public string $fund,
        public Frequency $frequency,
        public ?string $pledge,
    ) {
    }

    /**
     * The line of a one-time gift, or of the first gift of a monthly pledge, to the fund.
     *
     * @throws DonationRefused when `$fund` is not a fund identifier
     */
    public static function of(string $fund, Frequency $frequency): self
    {
        return self::parse($fund.':'.$frequency->value)
            ?? throw DonationRefused::because(\sprintf('"%s" is not a fund identifier.', DonationRefused::excerpt($fund)));
    }

    /**
     * The line of a later charge of the pledge.
     */
    public static function renewal(Pledge $pledge): self
    {
        return new self($pledge->fund, Frequency::Monthly, $pledge->id);
    }

    /**
     * The line a sellable identifier names, or null when it names none: whatever a cart sends is read here first.
     */
    public static function parse(string $id): ?self
    {
        $parts = explode(':', $id);

        if (\count($parts) < 2 || \count($parts) > 3 || 1 !== preg_match(Fund::ID_PATTERN, $parts[0])) {
            return null;
        }

        $frequency = Frequency::tryFrom($parts[1]);

        if (null === $frequency) {
            return null;
        }

        $pledge = $parts[2] ?? null;

        if (null !== $pledge && (Frequency::Monthly !== $frequency || 1 !== preg_match(Pledge::ID_PATTERN, $pledge))) {
            return null;
        }

        return new self($parts[0], $frequency, $pledge);
    }

    /**
     * The sellable identifier, which `parse()` reads back.
     */
    public function id(): string
    {
        return $this->fund.':'.$this->frequency->value.(null === $this->pledge ? '' : ':'.$this->pledge);
    }
}
