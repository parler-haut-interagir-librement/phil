<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\Model;

use DateTimeImmutable;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\PayoutMethod;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Offer;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Domain\ValueObject\Text;
use Phil\TradeInBundle\Domain\ValueObject\TradeInLine;

/**
 * Used items a seller brings to the shop, in two steps: a quote estimated from what the seller declared, then an
 * inspection that prices what the shop saw; the seller is then paid in credit or in cash, or declines.
 */
final class TradeIn
{
    public const int MAX_LINES = 200;

    /**
     * @param list<TradeInLine> $lines
     */
    private function __construct(
        public readonly string $id,
        public readonly string $holder,
        public readonly Currency $currency,
        private TradeInStatus $status,
        private array $lines,
        public readonly DateTimeImmutable $quotedAt,
        public readonly DateTimeImmutable $validUntil,
        private ?DateTimeImmutable $inspectedAt,
        private ?PayoutMethod $payout,
        private ?Money $paid,
        private ?SellerIdentity $seller,
        private ?string $declineReason,
        private ?DateTimeImmutable $closedAt,
    ) {
    }

    /**
     * @param list<TradeInLine> $lines
     */
    public static function quote(string $id, string $holder, Currency $currency, array $lines, DateTimeImmutable $quotedAt, DateTimeImmutable $validUntil): self
    {
        return self::restore($id, $holder, $currency, TradeInStatus::Quoted, $lines, $quotedAt, $validUntil, null, null, null, null, null, null);
    }

    /**
     * A trade-in as stored, checked against the rules of its status.
     *
     * @param list<TradeInLine> $lines
     */
    public static function restore(
        string $id,
        string $holder,
        Currency $currency,
        TradeInStatus $status,
        array $lines,
        DateTimeImmutable $quotedAt,
        DateTimeImmutable $validUntil,
        ?DateTimeImmutable $inspectedAt,
        ?PayoutMethod $payout,
        ?Money $paid,
        ?SellerIdentity $seller,
        ?string $declineReason,
        ?DateTimeImmutable $closedAt,
    ): self {
        if ([] === $lines || \count($lines) > self::MAX_LINES) {
            throw InvalidTradeIn::because(\sprintf('A trade-in holds 1 to %d lines.', self::MAX_LINES));
        }

        foreach ($lines as $line) {
            if (!$line->quotedUnitCash->currency->equals($currency)) {
                throw InvalidTradeIn::because('Every line of a trade-in is priced in its currency.');
            }
        }

        if ($validUntil < $quotedAt) {
            throw InvalidTradeIn::because('A quote is valid from the moment it is made.');
        }

        $tradeIn = new self(
            Text::reference($id, 'The identifier of a trade-in'),
            Text::reference($holder, 'The seller of a trade-in'),
            $currency,
            $status,
            $lines,
            $quotedAt,
            $validUntil,
            $inspectedAt,
            $payout,
            $paid,
            $seller,
            null === $declineReason ? null : Text::printable($declineReason, 255, 'The reason a trade-in is declined'),
            $closedAt,
        );
        $tradeIn->checkState();

        return $tradeIn;
    }

    public function status(): TradeInStatus
    {
        return $this->status;
    }

    /**
     * @return list<TradeInLine>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    public function inspectedAt(): ?DateTimeImmutable
    {
        return $this->inspectedAt;
    }

    public function payout(): ?PayoutMethod
    {
        return $this->payout;
    }

    /**
     * What the seller was paid, in credit or in cash.
     */
    public function paid(): ?Money
    {
        return $this->paid;
    }

    public function seller(): ?SellerIdentity
    {
        return $this->seller;
    }

    public function declineReason(): ?string
    {
        return $this->declineReason;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function isValidAt(DateTimeImmutable $at): bool
    {
        return $at <= $this->validUntil;
    }

    /**
     * The estimate made from what the seller declared.
     */
    public function quotedCash(): Money
    {
        return Money::sum(...array_map(static fn (TradeInLine $line): Money => $line->quotedCash(), $this->lines));
    }

    /**
     * What the inspected items are worth, in cash and in credit.
     */
    public function offer(CreditBonus $bonus): Offer
    {
        if (TradeInStatus::Inspected !== $this->status) {
            throw InvalidTradeIn::because('A trade-in makes its offer once inspected, until it is paid or declined.');
        }

        $cash = $this->offeredCash();

        return new Offer($cash, $bonus->creditFor($cash));
    }

    /**
     * Puts the inspected lines in place of the quoted ones, every line inspected; an inspection may be done again until
     * the trade-in is paid or declined.
     *
     * @param list<TradeInLine> $inspected
     */
    public function inspect(array $inspected, DateTimeImmutable $at): void
    {
        $this->checkOpen();

        if (\count($inspected) !== \count($this->lines)) {
            throw InvalidTradeIn::because('An inspection covers every line of the trade-in.');
        }

        foreach ($inspected as $index => $line) {
            $quoted = $this->lines[$index];

            if (!$line->isInspected() || $line->sku !== $quoted->sku || $line->quantity !== $quoted->quantity || !$line->quotedUnitCash->equals($quoted->quotedUnitCash)) {
                throw InvalidTradeIn::because(\sprintf('Line %d is inspected as it was quoted.', $index));
            }
        }

        $this->lines = $inspected;
        $this->inspectedAt = $at;
        $this->status = TradeInStatus::Inspected;
    }

    /**
     * Pays the offer in store credit; the seller's identity, when the shop's policy asks for it.
     */
    public function payInCredit(CreditBonus $bonus, ?SellerIdentity $seller, DateTimeImmutable $at): Money
    {
        $credit = $this->payable($bonus)->credit;
        $this->close(TradeInStatus::Paid, $at);
        $this->payout = PayoutMethod::Credit;
        $this->paid = $credit;
        $this->seller = $seller;

        return $credit;
    }

    /**
     * Pays the offer in cash, which is never paid without the seller's identity.
     */
    public function payInCash(SellerIdentity $seller, DateTimeImmutable $at): Money
    {
        $cash = $this->payable(CreditBonus::none())->cash;
        $this->close(TradeInStatus::Paid, $at);
        $this->payout = PayoutMethod::Cash;
        $this->paid = $cash;
        $this->seller = $seller;

        return $cash;
    }

    /**
     * The seller keeps the items, or the shop takes none of them.
     */
    public function decline(string $reason, DateTimeImmutable $at): void
    {
        $this->checkOpen();
        $this->declineReason = Text::printable($reason, 255, 'The reason a trade-in is declined');
        $this->close(TradeInStatus::Declined, $at);
    }

    private function payable(CreditBonus $bonus): Offer
    {
        $offer = $this->offer($bonus);

        if ($offer->cash->isZero()) {
            throw InvalidTradeIn::because('A trade-in of which the shop accepts nothing is declined, not paid.');
        }

        return $offer;
    }

    private function close(TradeInStatus $status, DateTimeImmutable $at): void
    {
        $this->status = $status;
        $this->closedAt = $at;
    }

    private function offeredCash(): Money
    {
        return Money::sum(...array_map(static fn (TradeInLine $line): Money => $line->offeredCash(), $this->lines));
    }

    private function checkOpen(): void
    {
        if ($this->status->isClosed()) {
            throw InvalidTradeIn::because(\sprintf('The trade-in %s is %s.', $this->id, $this->status->value));
        }
    }

    private function checkState(): void
    {
        $inspected = array_filter($this->lines, static fn (TradeInLine $line): bool => $line->isInspected());
        $expected = match ($this->status) {
            TradeInStatus::Quoted => [] === $inspected && !$this->inspectedAt instanceof DateTimeImmutable && !$this->closedAt instanceof DateTimeImmutable,
            TradeInStatus::Inspected => \count($inspected) === \count($this->lines) && $this->inspectedAt instanceof DateTimeImmutable && !$this->closedAt instanceof DateTimeImmutable,
            TradeInStatus::Paid => \count($inspected) === \count($this->lines) && $this->inspectedAt instanceof DateTimeImmutable && $this->closedAt instanceof DateTimeImmutable,
            TradeInStatus::Declined => $this->closedAt instanceof DateTimeImmutable && null !== $this->declineReason,
        };
        $paid = TradeInStatus::Paid === $this->status;

        if (!$expected || $paid !== ($this->payout instanceof PayoutMethod) || $paid !== ($this->paid instanceof Money) || (!$paid && $this->seller instanceof SellerIdentity) || ($paid && null !== $this->declineReason) || (TradeInStatus::Declined !== $this->status && null !== $this->declineReason)) {
            throw InvalidTradeIn::because(\sprintf('A %s trade-in is not stored this way.', $this->status->value));
        }

        if ($this->paid instanceof Money) {
            $this->checkPayment($this->paid);
        }
    }

    private function checkPayment(Money $paid): void
    {
        $cash = $this->offeredCash();

        if (PayoutMethod::Cash === $this->payout && (!$this->seller instanceof SellerIdentity || !$paid->equals($cash))) {
            throw InvalidTradeIn::because('Cash pays the offer, to a seller whose identity was checked.');
        }

        if (PayoutMethod::Credit === $this->payout && ($cash->isZero() || !$paid->currency->equals($this->currency) || $paid->isLessThan($cash) || $paid->isGreaterThan(CreditBonus::maximum()->creditFor($cash)))) {
            throw InvalidTradeIn::because('Credit pays the offer and at most its double.');
        }
    }
}
