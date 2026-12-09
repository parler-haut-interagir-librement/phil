<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Tests\Unit\Fixture\MemorySourceSite;
use Phil\ContentTransfer\Tests\Unit\Fixture\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Exporter::class)]
final class ExporterTest extends TestCase
{
    private MemorySourceSite $source;

    private Exporter $exporter;

    protected function setUp(): void
    {
        $this->source = new MemorySourceSite();
        $this->source->add(Samples::page());
        $this->source->add(Samples::picture(), Samples::PICTURE);
        $this->source->add(Samples::author());
        $this->source->add(Samples::linked());

        $this->exporter = new Exporter($this->source, new MockClock('2026-12-05 10:00:00+00:00'));
    }

    /**
     * @param list<Item> $items
     *
     * @return list<string>
     */
    private function keys(array $items): array
    {
        return array_map(static fn (Item $item): string => $item->ref->key(), $items);
    }

    public function testAnExportFollowsTheReferencesWithTheBytesOfTheFiles(): void
    {
        $package = $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')]);

        self::assertEquals(Samples::package(), $package);
        self::assertSame(['page:1', 'media:plan', 'author:ana', 'page:2'], $this->source->loaded);
    }

    public function testTheDepthBoundsWhatIsFollowed(): void
    {
        $this->source->add(new Item(new ItemRef('page', '2'), [], [new ItemRef('page', '3')]));
        $this->source->add(new Item(new ItemRef('page', '3'), [], [new ItemRef('page', '4')]));
        $this->source->add(new Item(new ItemRef('page', '4')));

        self::assertSame(['page:1'], $this->keys($this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 0)->items()));
        self::assertSame(['page:1', 'media:plan', 'author:ana', 'page:2'], $this->keys($this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 1)->items()));
        self::assertSame(['page:1', 'media:plan', 'author:ana', 'page:2', 'page:3'], $this->keys($this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 2)->items()));
        self::assertSame(['page:1', 'media:plan', 'author:ana', 'page:2', 'page:3', 'page:4'], $this->keys($this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 10)->items()));
    }

    public function testTheDefaultDepthIsThree(): void
    {
        $this->source->add(new Item(new ItemRef('page', '2'), [], [new ItemRef('page', '3')]));
        $this->source->add(new Item(new ItemRef('page', '3'), [], [new ItemRef('page', '4')]));
        $this->source->add(new Item(new ItemRef('page', '4'), [], [new ItemRef('page', '5')]));
        $this->source->add(new Item(new ItemRef('page', '5')));

        self::assertSame(['page:1', 'media:plan', 'author:ana', 'page:2', 'page:3', 'page:4'], self::keys($this->exporter->export(Samples::origin(), [new ItemRef('page', '1')])->items()));
        self::assertSame(['page:1'], self::keys($this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 0, 1)->items()));
    }

    public function testRootsAreGivenOnceAndAReferenceTheSourceDoesNotGiveIsLeftOut(): void
    {
        $this->source->add(new Item(new ItemRef('page', '5'), [], [new ItemRef('page', 'gone')]));
        $package = $this->exporter->export(Samples::origin(), [new ItemRef('page', '5'), new ItemRef('page', '2'), new ItemRef('page', '5')]);

        self::assertEquals([new ItemRef('page', '5'), new ItemRef('page', '2')], $package->roots);
        self::assertSame(['page:5', 'page:2', 'page:1', 'media:plan', 'author:ana'], $this->keys($package->items()));
        self::assertNull($package->item(new ItemRef('page', 'gone')));
    }

    public function testAMissingRootIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The source site has no item "page:gone" to export.');

        $this->exporter->export(Samples::origin(), [new ItemRef('page', 'gone')]);
    }

    public function testAnItemGivenForAnotherIsRefused(): void
    {
        $this->source->substitute(new ItemRef('author', 'ana'), new Item(new ItemRef('author', 'bob')));

        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The source site gave the item "author:bob" for "author:ana".');

        $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')]);
    }

    public function testTheItemLimitStopsTheExport(): void
    {
        self::assertCount(4, $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 3, 4)->items());

        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The export holds more than 3 items.');

        $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 3, 3);
    }

    public function testBadBoundsAreRefused(): void
    {
        foreach ([[-1, 10], [11, 10], [3, 0], [3, 10001]] as [$depth, $max]) {
            try {
                $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], $depth, $max);
                self::fail('The bounds are refused.');
            } catch (InvalidTransfer $exception) {
                self::assertMatchesRegularExpression('/^An export (follows references 0 to 10 levels deep|holds 1 to 10000 items)\.$/', $exception->getMessage());
            }
        }

        self::assertCount(1, $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 0, 10000)->items());
    }
}
