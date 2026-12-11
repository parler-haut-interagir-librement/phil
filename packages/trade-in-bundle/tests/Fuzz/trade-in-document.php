<?php

declare(strict_types=1);

/*
 * A stored trade-in, as the stores keep it in its JSON document, read strictly: any input is refused with
 * InvalidTradeIn alone, or read as a trade-in that writes itself back the same, and that never pays less than it
 * offered.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Infrastructure\Storage\TradeInDocument;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $tradeIn = TradeInDocument::decode('T-1', $input);
    } catch (InvalidTradeIn) {
        return;
    }

    $written = TradeInDocument::encode($tradeIn);

    if (TradeInDocument::encode(TradeInDocument::decode('T-1', $written)) !== $written) {
        throw new LogicException('A trade-in does not read back what it wrote.');
    }

    if (TradeInStatus::Paid === $tradeIn->status()) {
        $offered = 0;

        foreach ($tradeIn->lines() as $line) {
            $offered += $line->offeredCash()->minorUnits;
        }

        if (!$tradeIn->paid() instanceof Money || $tradeIn->paid()->minorUnits < $offered || 0 === $offered) {
            throw new LogicException('A paid trade-in pays less than its offer, or nothing.');
        }
    }
});
