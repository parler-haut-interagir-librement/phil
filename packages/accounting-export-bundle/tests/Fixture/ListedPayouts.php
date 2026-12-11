<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Fixture;

use DateTimeImmutable;
use Override;
use Phil\AccountingExportBundle\Application\Port\PayoutSource;
use Phil\AccountingExportBundle\Domain\ValueObject\Activity;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Two payouts, on 2026-12-01 and 2026-12-02, given back for the days asked.
 */
final class ListedPayouts implements PayoutSource
{
    /** @var list<array{DateTimeImmutable, DateTimeImmutable}> */
    public array $asked = [];

    #[Override]
    public function payouts(DateTimeImmutable $from, DateTimeImmutable $to): iterable
    {
        $this->asked[] = [$from, $to];
        $cad = Currency::of('CAD');
        $payouts = [
            Payout::of('po_1', new DateTimeImmutable('2026-12-01'), Money::of(10_150, $cad), [
                Activity::sale('R-1', Money::of(10_000, $cad), ['GST' => Money::of(500, $cad)]),
                Activity::fee('fee-1', Money::of(350, $cad)),
            ]),
            Payout::of('=po_2', new DateTimeImmutable('2026-12-02'), Money::of(2_500, $cad), [
                Activity::giftCardSold('GC-1', Money::of(2_500, $cad)),
            ]),
        ];

        foreach ($payouts as $payout) {
            if ($payout->depositedOn >= $from && $payout->depositedOn <= $to) {
                yield $payout;
            }
        }
    }
}
