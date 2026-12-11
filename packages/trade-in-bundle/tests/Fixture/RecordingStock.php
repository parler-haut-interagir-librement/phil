<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Fixture;

use DateTimeImmutable;
use Override;
use Phil\TradeInBundle\Application\Port\TradedInStock;
use Phil\TradeInBundle\Domain\Model\TradeIn;

final class RecordingStock implements TradedInStock
{
    /** @var list<array{TradeIn, DateTimeImmutable}> */
    public array $received = [];

    #[Override]
    public function receive(TradeIn $tradeIn, DateTimeImmutable $at): void
    {
        $this->received[] = [$tradeIn, $at];
    }
}
