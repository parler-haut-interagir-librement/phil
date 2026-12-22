<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;

/**
 * The largest paste a buyer may hand, five hundred lines, on a catalogue in memory and the core's own order modifier,
 * so that the bundle's own work shows: its preview, then its apply into an empty cart.
 */
#[Groups('commerce-quick-order')]
final readonly class QuickOrderBench
{
    private Shop $shop;

    private string $paste;

    public function __construct()
    {
        $this->shop = new Shop();
        $rows = [];

        for ($i = 0; $i < 500; ++$i) {
            $this->shop->catalogue->sell('SKU-'.$i);
            $rows[] = 'SKU-'.$i."\t".($i % 9 + 1);
        }

        $this->paste = implode("\n", $rows);
    }

    public function benchPreviewFiveHundredLines(): void
    {
        $this->shop->quickOrder->preview(Shop::cart(), $this->paste, PasteMode::SetTo);
    }

    public function benchApplyFiveHundredLines(): void
    {
        $this->shop->quickOrder->apply(Shop::cart(), $this->paste, PasteMode::SetTo, Shop::at());
    }
}
