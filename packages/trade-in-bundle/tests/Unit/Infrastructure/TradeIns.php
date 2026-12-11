<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Domain\ValueObject\Item;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Domain\ValueObject\TradeInLine;

/**
 * Trade-ins in each status, at moments given in UTC as the stores read them back.
 */
final class TradeIns
{
    public static function quoted(string $id = 'T-1', string $holder = 'C-1', string $at = '2026-12-01 10:00:00'): TradeIn
    {
        return TradeIn::quote($id, $holder, Currency::of('CAD'), [
            TradeInLine::quoted(Item::of('CARD-1', 'Une carte « rare »', Condition::Good, 2), self::cad(100)),
            TradeInLine::quoted(Item::of('BOX-1', 'A box/set', Condition::LikeNew, 1), self::cad(1000)),
        ], self::at($at), self::at($at)->modify('+14 days'));
    }

    public static function inspected(string $id = 'T-1', string $holder = 'C-1', string $at = '2026-12-01 10:00:00'): TradeIn
    {
        $tradeIn = self::quoted($id, $holder, $at);
        [$card, $box] = $tradeIn->lines();
        $tradeIn->inspect([$card->inspected(Condition::Fair, 1, self::cad(60)), $box->inspected(Condition::LikeNew, 1, self::cad(1000))], self::at($at)->modify('+1 day'));

        return $tradeIn;
    }

    public static function paidInCash(string $id = 'T-1', string $holder = 'C-1', string $at = '2026-12-01 10:00:00'): TradeIn
    {
        $tradeIn = self::inspected($id, $holder, $at);
        $tradeIn->payInCash(SellerIdentity::of('Ada', 'Licence', '…5678', 'staff-1', self::at($at)), self::at($at)->modify('+1 day +1 hour'));

        return $tradeIn;
    }

    public static function paidInCredit(string $id = 'T-1', string $holder = 'C-1', string $at = '2026-12-01 10:00:00'): TradeIn
    {
        $tradeIn = self::inspected($id, $holder, $at);
        $tradeIn->payInCredit(CreditBonus::ofPercent('25'), null, self::at($at)->modify('+1 day +1 hour'));

        return $tradeIn;
    }

    public static function declined(string $id = 'T-1', string $holder = 'C-1', string $at = '2026-12-01 10:00:00'): TradeIn
    {
        $tradeIn = self::quoted($id, $holder, $at);
        $tradeIn->decline('The seller kept them', self::at($at)->modify('+1 day'));

        return $tradeIn;
    }

    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    private static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }
}
