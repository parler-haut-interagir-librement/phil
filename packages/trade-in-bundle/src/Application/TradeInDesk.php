<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Application;

use Closure;
use DateTimeImmutable;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Application\Port\CreditPayout;
use Phil\TradeInBundle\Application\Port\TradedInStock;
use Phil\TradeInBundle\Application\Port\TradeInTransactions;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\Exception\TradeInNotFound;
use Phil\TradeInBundle\Domain\IdentityPolicy;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\PayoutMethod;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Inspection;
use Phil\TradeInBundle\Domain\ValueObject\Item;
use Phil\TradeInBundle\Domain\ValueObject\Offer;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Domain\ValueObject\TradeInLine;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What the shop does with a trade-in: quotes it from the buylist, prices it again once the items are inspected, then
 * pays it in store credit or in cash, or records that it was declined.
 *
 * Each change reads the trade-in, changes it and saves it in one transaction of the store.
 */
final readonly class TradeInDesk
{
    public function __construct(
        private TradeInRepository $tradeIns,
        private BuylistRepository $buylist,
        private TradeInTransactions $transactions,
        private CreditPayout $credit,
        private ClockInterface $clock,
        private CreditBonus $bonus,
        private int $validityDays,
        private IdentityPolicy $identityPolicy,
        private ?TradedInStock $stock = null,
    ) {
    }

    /**
     * Estimates what the seller declared from the buylist; every item must be on it, in the condition declared and the
     * currency of the trade-in, and within its limit.
     *
     * @param list<Item> $items
     */
    public function quote(string $holder, Currency $currency, array $items): TradeIn
    {
        $now = $this->clock->now();
        $lines = array_map(fn (Item $item): TradeInLine => TradeInLine::quoted($item, $this->priced($item->sku, $item->condition, $item->quantity, $currency)->cash), $items);
        $tradeIn = TradeIn::quote(Uuid::v7()->toRfc4122(), $holder, $currency, $lines, $now, $now->modify(\sprintf('+%d days', $this->validityDays)));
        $this->tradeIns->save($tradeIn);

        return $tradeIn;
    }

    public function get(string $id): TradeIn
    {
        return $this->tradeIns->find($id) ?? throw TradeInNotFound::withId($id);
    }

    /**
     * @return list<TradeIn>
     */
    public function ofHolder(string $holder): array
    {
        return $this->tradeIns->ofHolder($holder);
    }

    /**
     * Prices each line as the shop found it. While the quote is valid, an item in the condition declared keeps its quoted
     * price, and one in another condition gets the buylist price of that condition, never more than quoted; once the
     * quote has expired, the buylist price of the condition found applies.
     *
     * @param list<Inspection> $inspections one per line
     */
    public function inspect(string $id, array $inspections): TradeIn
    {
        return $this->change($id, function (TradeIn $tradeIn) use ($inspections): void {
            $now = $this->clock->now();
            $lines = $tradeIn->lines();
            $byLine = [];

            foreach ($inspections as $inspection) {
                if (!\array_key_exists($inspection->line, $lines)) {
                    throw InvalidTradeIn::because(\sprintf('The trade-in has no line %d.', $inspection->line));
                }

                if (\array_key_exists($inspection->line, $byLine)) {
                    throw InvalidTradeIn::because(\sprintf('Line %d is inspected once.', $inspection->line));
                }

                $byLine[$inspection->line] = $inspection;
            }

            $tradeIn->inspect(array_map(function (TradeInLine $line, int $index) use ($byLine, $tradeIn, $now): TradeInLine {
                $inspection = $byLine[$index] ?? throw InvalidTradeIn::because('An inspection covers every line of the trade-in.');

                return $line->inspected($inspection->condition, $inspection->accepted, $this->unitCash($tradeIn, $line, $inspection, $now));
            }, $lines, array_keys($lines)), $now);
        });
    }

    public function offer(string $id): Offer
    {
        return $this->get($id)->offer($this->bonus);
    }

    /**
     * Grants the credit of the offer under a key of the trade-in, then records the payment: retried after a failure, the
     * credit is not granted twice.
     */
    public function payInCredit(string $id, ?SellerIdentity $seller = null): TradeIn
    {
        if (!$seller instanceof SellerIdentity && $this->identityPolicy->requiresIdentityFor(PayoutMethod::Credit)) {
            throw InvalidTradeIn::because("The shop checks the seller's identity before any payment.");
        }

        return $this->change($id, function (TradeIn $tradeIn) use ($seller): void {
            $now = $this->clock->now();
            $credit = $tradeIn->offer($this->bonus)->credit;
            $this->credit->grant($tradeIn->holder, $credit, $now, 'Trade-in '.$tradeIn->id, 'trade-in:'.$tradeIn->id);
            $tradeIn->payInCredit($this->bonus, $seller, $now);
            $this->stock?->receive($tradeIn, $now);
        });
    }

    /**
     * Records the cash handed to the seller, whose identity the shop has checked.
     */
    public function payInCash(string $id, SellerIdentity $seller): TradeIn
    {
        return $this->change($id, function (TradeIn $tradeIn) use ($seller): void {
            $now = $this->clock->now();
            $tradeIn->payInCash($seller, $now);
            $this->stock?->receive($tradeIn, $now);
        });
    }

    public function decline(string $id, string $reason): TradeIn
    {
        return $this->change($id, fn (TradeIn $tradeIn) => $tradeIn->decline($reason, $this->clock->now()));
    }

    private function unitCash(TradeIn $tradeIn, TradeInLine $line, Inspection $inspection, DateTimeImmutable $now): Money
    {
        if (0 === $inspection->accepted) {
            return Money::zero($tradeIn->currency);
        }

        $honoured = $tradeIn->isValidAt($now);

        if ($honoured && $inspection->condition === $line->declaredCondition) {
            return $line->quotedUnitCash;
        }

        $cash = $this->priced($line->sku, $inspection->condition, $inspection->accepted, $tradeIn->currency)->cash;

        return $honoured && $cash->isGreaterThan($line->quotedUnitCash) ? $line->quotedUnitCash : $cash;
    }

    private function priced(string $sku, Condition $condition, int $quantity, Currency $currency): BuylistPrice
    {
        $price = $this->buylist->find($sku, $condition);

        if (!$price instanceof BuylistPrice || !$price->cash->currency->equals($currency)) {
            throw InvalidTradeIn::because(\sprintf('The shop does not buy %s in %s condition in %s.', $sku, $condition->value, $currency->code));
        }

        if (null !== $price->limit && $quantity > $price->limit) {
            throw InvalidTradeIn::because(\sprintf('The shop buys at most %d units of %s in %s condition at once.', $price->limit, $sku, $condition->value));
        }

        return $price;
    }

    /**
     * @param Closure(TradeIn): void $change
     */
    private function change(string $id, Closure $change): TradeIn
    {
        return $this->transactions->run(function () use ($id, $change): TradeIn {
            $tradeIn = $this->get($id);
            $change($tradeIn);
            $this->tradeIns->save($tradeIn);

            return $tradeIn;
        });
    }
}
