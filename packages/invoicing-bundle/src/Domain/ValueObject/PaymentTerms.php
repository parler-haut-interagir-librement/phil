<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\Money\Money;
use Phil\Tax\Exception\TaxException;
use Phil\Tax\TaxRate;

/**
 * When an invoice falls due, and the discount its customer earns by settling it early: "2 % 10, net 30" is 30 days
 * to pay, less 2 % of the total when the balance is settled within 10 days of the issue. The period of the discount is
 * part of the terms, never implied, so that the invoice can print both dates.
 */
final readonly class PaymentTerms
{
    public const int MAX_DAYS = 365;

    private function __construct(
        public int $netDays,
        public int $discountPartsPerMillion,
        public int $discountDays,
    ) {
    }

    public static function net(int $days): self
    {
        if ($days < 0 || $days > self::MAX_DAYS) {
            throw InvalidInvoice::because(\sprintf('An invoice falls due 0 to %d days after its issue.', self::MAX_DAYS));
        }

        return new self($days, 0, 0);
    }

    /**
     * Net terms, with an early payment discount when a percentage is given.
     */
    public static function of(int $netDays, ?string $discountPercent = null, int $discountDays = 0): self
    {
        $terms = self::net($netDays);

        return null === $discountPercent ? $terms : $terms->withEarlyPaymentDiscount($discountPercent, $discountDays);
    }

    /**
     * @param string $percent the discount as a decimal percentage, as the terms print it: "2", "1.5"
     */
    public function withEarlyPaymentDiscount(string $percent, int $days): self
    {
        try {
            $partsPerMillion = TaxRate::ofPercent('DISCOUNT', $percent)->partsPerMillion;
        } catch (TaxException) {
            throw InvalidInvoice::because(\sprintf('"%s" is not a percentage: up to three digits and four decimals.', $percent));
        }

        return $this->withEarlyPaymentDiscountOf($partsPerMillion, $days);
    }

    /**
     * @param int $partsPerMillion the discount in parts per million of the total: 20 000 for 2 %
     */
    public function withEarlyPaymentDiscountOf(int $partsPerMillion, int $days): self
    {
        if ($partsPerMillion < 1 || $partsPerMillion >= TaxRate::ONE_MILLION) {
            throw InvalidInvoice::because('An early payment discount is above 0 % and below 100 %.');
        }

        if ($days < 0 || $days >= $this->netDays) {
            throw InvalidInvoice::because('The period of an early payment discount ends before the invoice falls due.');
        }

        return new self($this->netDays, $partsPerMillion, $days);
    }

    public function hasEarlyPaymentDiscount(): bool
    {
        return $this->discountPartsPerMillion > 0;
    }

    /**
     * The discount as a decimal percentage, without trailing zeros: "2", "1.5".
     */
    public function discountPercent(): string
    {
        return TaxRate::of('DISCOUNT', $this->discountPartsPerMillion)->percent();
    }

    public function dueOn(DateTimeImmutable $issuedOn): DateTimeImmutable
    {
        return $issuedOn->modify(\sprintf('+%d days', $this->netDays));
    }

    /**
     * The last day the discount is earned, or `null` without one.
     */
    public function discountUntil(DateTimeImmutable $issuedOn): ?DateTimeImmutable
    {
        return $this->hasEarlyPaymentDiscount() ? $issuedOn->modify(\sprintf('+%d days', $this->discountDays)) : null;
    }

    /**
     * The discount on a total, rounded to the nearest unit by Money::allocate(), which never loses or adds one.
     */
    public function discountOn(Money $total): Money
    {
        return $this->hasEarlyPaymentDiscount() ? $total->allocate($this->discountPartsPerMillion, TaxRate::ONE_MILLION - $this->discountPartsPerMillion)[0] : Money::zero($total->currency);
    }
}
