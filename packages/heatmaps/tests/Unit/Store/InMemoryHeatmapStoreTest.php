<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit\Store;

use Phil\Heatmaps\DeviceClass;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\ScrollBand;
use Phil\Heatmaps\Store\HeatmapKey;
use Phil\Heatmaps\Store\InMemoryHeatmapStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryHeatmapStore::class)]
#[CoversClass(HeatmapKey::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class InMemoryHeatmapStoreTest extends TestCase
{
    private function key(string $site = 'shop', string $period = '2026-12', DeviceClass $device = DeviceClass::Desktop): HeatmapKey
    {
        return new HeatmapKey($site, 'home', $device, HeatmapPeriod::fromString($period));
    }

    public function testCountsAddUpPerKey(): void
    {
        $store = new InMemoryHeatmapStore();
        $store->add($this->key(), [GridCell::page(), GridCell::of(1, 0, 0)], ScrollBand::at(3));
        $store->add($this->key(), [GridCell::page()], ScrollBand::at(3));
        $store->add($this->key(), [], null);
        $store->add($this->key(device: DeviceClass::Mobile), [GridCell::page()], ScrollBand::at(4));

        self::assertSame(['0/0/0' => 2, '1/0/0' => 1], $store->cellCounts($this->key()));
        self::assertSame([3 => 2], $store->scrollCounts($this->key()));
        self::assertSame(['0/0/0' => 1], $store->cellCounts($this->key(device: DeviceClass::Mobile)));
        self::assertSame([4 => 1], $store->scrollCounts($this->key(device: DeviceClass::Mobile)));
        self::assertSame([], $store->cellCounts($this->key(site: 'other')));
        self::assertSame([], $store->scrollCounts($this->key(site: 'other')));
    }

    public function testASiteForgetsThePeriodsBeforeAGivenOneOnly(): void
    {
        $store = new InMemoryHeatmapStore();

        foreach (['2026-10', '2026-11', '2026-12'] as $period) {
            $store->add($this->key(period: $period), [GridCell::page()], ScrollBand::at(1));
            $store->add($this->key('other', $period), [GridCell::page()], ScrollBand::at(1));
        }

        $store->forgetBefore('shop', HeatmapPeriod::fromString('2026-11'));

        self::assertSame([], $store->cellCounts($this->key(period: '2026-10')));
        self::assertSame([], $store->scrollCounts($this->key(period: '2026-10')));
        self::assertSame(['0/0/0' => 1], $store->cellCounts($this->key(period: '2026-11')));
        self::assertSame([1 => 1], $store->scrollCounts($this->key(period: '2026-11')));
        self::assertSame(['0/0/0' => 1], $store->cellCounts($this->key('other', '2026-10')));
    }

    public function testAKeyNamesItsMapWithoutAmbiguity(): void
    {
        self::assertSame("shop\0home\0desktop\x002026-12", $this->key()->toString());
        self::assertSame(str_repeat('a', 255), $this->key(str_repeat('a', 255))->site);
        self::assertSame('~', $this->key('~')->site);
        self::assertSame('!', $this->key('!')->site);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notSites(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'a space' => ['my shop'];
        yield 'a control character' => ["shop\x1F"];
        yield 'a delete character' => ["shop\x7F"];
        yield 'a null byte' => ["shop\0"];
    }

    #[DataProvider('notSites')]
    public function testASiteReferenceIsAStableKey(string $site): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A site reference is 1 to 255 bytes, without space or control character.'));

        $this->key($site);
    }
}
