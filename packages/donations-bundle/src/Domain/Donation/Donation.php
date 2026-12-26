<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Donation;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\Money\Money;

/**
 * A gift received: one line of type `donation` of an order paid in full, with what the donor chose beside the amount —
 * a name it is made in, a message, whether they stay anonymous — and what was refunded of it since. A message stays
 * private unless the donor chose to show it; an anonymous donor's name is never shown.
 *
 * It names the official tax receipt issued for it, if any, and forgets on request who gave it and whom to tell of it.
 */
final class Donation
{
    /** The longest message, in characters. */
    public const int MAX_MESSAGE = 280;

    /** The longest identifier, in bytes. */
    public const int MAX_ID = 191;

    /** The longest serial number of a tax receipt, in characters. */
    public const int MAX_TAX_RECEIPT = 32;

    private Money $refunded;

    /**
     * @param string      $id         the order's number and the line's place in it, as `idFor()` gives it
     * @param string|null $customer   the stable identifier of the donor's account in commerce, null for a guest
     * @param string|null $pledge     the monthly pledge the gift opens or charges, null for a one-time gift
     * @param string|null $taxReceipt the serial number of the official tax receipt issued for the gift
     *
     * @throws DonationRefused when the identifier is empty or too long, the amount is not positive, the message is
     *                         longer than 280 characters, a one-time gift names a pledge or a monthly one names none, or
     *                         the refunded amount is negative, above the amount or in another currency
     */
    public function __construct(
        public readonly string $id,
        public readonly string $fund,
        public readonly Money $amount,
        public readonly Frequency $frequency,
        public readonly string $orderNumber,
        public private(set) ?string $customer,
        public readonly DateTimeImmutable $receivedAt,
        public readonly ?string $pledge = null,
        public private(set) ?Tribute $tribute = null,
        public private(set) ?string $message = null,
        public private(set) bool $publicMessage = false,
        public private(set) bool $anonymous = false,
        ?Money $refunded = null,
        private ?string $taxReceipt = null,
    ) {
        if ('' === $id || \strlen($id) > self::MAX_ID) {
            throw DonationRefused::because(\sprintf('A donation identifier is 1 to %d bytes.', self::MAX_ID));
        }

        if (!$amount->isPositive()) {
            throw DonationRefused::because(\sprintf('The donation %s gives a positive amount.', $id));
        }

        if (null !== $message && mb_strlen($message) > self::MAX_MESSAGE) {
            throw DonationRefused::because(\sprintf('The message of the donation %s is %d characters at most.', $id, self::MAX_MESSAGE));
        }

        if ((Frequency::Monthly === $frequency) !== (null !== $pledge)) {
            throw DonationRefused::because(\sprintf('The donation %s names a pledge when it is monthly, and only then.', $id));
        }

        $this->refunded = $refunded ?? Money::zero($amount->currency);

        if ($this->refunded->isNegative() || $this->refunded->isGreaterThan($amount)) {
            throw DonationRefused::because(\sprintf('What is refunded of the donation %s is from nothing to its amount.', $id));
        }
    }

    /**
     * The identifier of the gift at `$position`, counted from 1 among the order's lines.
     */
    public static function idFor(string $orderNumber, int $position): string
    {
        return $orderNumber.'#'.$position;
    }

    /**
     * The place of the gift's line in its order, read from its identifier: what orders the gifts of an order.
     */
    public function position(): int
    {
        $hash = strrpos($this->id, '#');

        return false === $hash ? 0 : (int) substr($this->id, $hash + 1);
    }

    public function refunded(): Money
    {
        return $this->refunded;
    }

    /**
     * What the gift gives once its refunds are taken off.
     */
    public function net(): Money
    {
        return $this->amount->subtract($this->refunded);
    }

    /**
     * Takes up to `$amount` off the gift, never below nothing.
     *
     * @return Money what was taken off: `$amount`, or what was left of the gift when it was less
     */
    public function refund(Money $amount): Money
    {
        $net = $this->net();
        $taken = $amount->isGreaterThan($net) ? $net : $amount;

        if ($taken->isNegative()) {
            return Money::zero($net->currency);
        }

        $this->refunded = $this->refunded->add($taken);

        return $taken;
    }

    public function taxReceipt(): ?string
    {
        return $this->taxReceipt;
    }

    /**
     * Keeps the serial number of the official tax receipt issued for the gift: one receipt per gift, ever.
     *
     * @throws DonationRefused when a receipt was issued already, or the serial number is not 1 to 32 visible ASCII
     *                         characters
     */
    public function recordTaxReceipt(string $serialNumber): void
    {
        if (null !== $this->taxReceipt) {
            throw DonationRefused::because(\sprintf('The donation %s already has the tax receipt %s.', $this->id, $this->taxReceipt));
        }

        if (1 !== preg_match('/^[\x21-\x7E]{1,'.self::MAX_TAX_RECEIPT.'}$/D', $serialNumber)) {
            throw DonationRefused::because(\sprintf('The serial number of a tax receipt is 1 to %d visible ASCII characters.', self::MAX_TAX_RECEIPT));
        }

        $this->taxReceipt = $serialNumber;
    }

    /**
     * Drops the address to tell of the gift, a third party's, once the notice is sent or no longer to be sent. The name
     * the gift is made in stays.
     */
    public function forgetTributeAddress(): void
    {
        if (null !== $this->tribute?->notify) {
            $this->tribute = new Tribute($this->tribute->kind, $this->tribute->name);
        }
    }

    /**
     * Drops who gave, their message and the name the gift is made in, and makes the gift anonymous. The amount, the
     * fund, the order and the tax receipt stay: the accounts need them.
     */
    public function forgetDonor(): void
    {
        $this->customer = null;
        $this->tribute = null;
        $this->message = null;
        $this->publicMessage = false;
        $this->anonymous = true;
    }

    /**
     * The message as the public sees it: null unless the donor chose to show it.
     */
    public function shownMessage(): ?string
    {
        return $this->publicMessage ? $this->message : null;
    }
}
