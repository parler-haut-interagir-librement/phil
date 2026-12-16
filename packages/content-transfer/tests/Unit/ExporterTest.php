<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\PackageJson;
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
        foreach ([[-1, 10, 1], [11, 10, 1], [3, 0, 1], [3, 10001, 1], [3, 10, 0], [3, 10, PackageJson::MAX_BYTES + 1]] as [$depth, $max, $bytes]) {
            try {
                $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], $depth, $max, $bytes);
                self::fail('The bounds are refused.');
            } catch (InvalidTransfer $exception) {
                self::assertMatchesRegularExpression('/^An export (follows references 0 to 10 levels deep|holds 1 to 10000 items|carries 1 to 67108864 bytes of media files)\.$/', $exception->getMessage());
            }
        }

        self::assertCount(1, $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 0, 10000, PackageJson::MAX_BYTES)->items());
        self::assertCount(1, $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 0, 10000, 1)->items());
    }

    public function testTheMediaBudgetCountsEachFileInBase64BeforeItIsRead(): void
    {
        self::assertCount(4, $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 3, 10, 16)->items());
        self::assertSame([['media:plan', \strlen(Samples::PICTURE)]], $this->source->read);

        $this->source->read = [];

        try {
            $this->exporter->export(Samples::origin(), [new ItemRef('page', '1')], 3, 10, 15);
            self::fail('The media files went past the budget.');
        } catch (InvalidTransfer $invalidTransfer) {
            self::assertSame('The media files of the export are more than 15 bytes in base 64.', $invalidTransfer->getMessage());
        }

        self::assertSame([], $this->source->read);
    }

    public function testThePaddingOfTheLastBlockIsCounted(): void
    {
        $bytes = Samples::PICTURE.'!';
        $this->source->add(new Item(new ItemRef('media', 'odd'), [], [], null, MediaFile::of('odd.png', 'image/png', $bytes)), $bytes);
        self::assertSame(20, \strlen(base64_encode($bytes)));

        self::assertCount(1, $this->exporter->export(Samples::origin(), [new ItemRef('media', 'odd')], 0, 10, 20)->items());

        $this->expectExceptionObject(InvalidTransfer::because('The media files of the export are more than 19 bytes in base 64.'));

        $this->exporter->export(Samples::origin(), [new ItemRef('media', 'odd')], 0, 10, 19);
    }

    public function testTheBudgetCountsTheFilesTogether(): void
    {
        $bytes = Samples::PICTURE.'!';
        $this->source->add(new Item(new ItemRef('media', 'odd'), [], [], null, MediaFile::of('odd.png', 'image/png', $bytes)), $bytes);
        $roots = [new ItemRef('media', 'plan'), new ItemRef('media', 'odd')];

        self::assertCount(2, $this->exporter->export(Samples::origin(), $roots, 0, 10, 36)->items());

        $this->expectExceptionObject(InvalidTransfer::because('The media files of the export are more than 35 bytes in base 64.'));

        $this->exporter->export(Samples::origin(), $roots, 0, 10, 35);
    }

    public function testTheSameBytesAreReadAndCountedOnce(): void
    {
        $this->source->add(new Item(new ItemRef('media', 'copy'), [], [], null, MediaFile::of('copy.png', 'image/png', Samples::PICTURE)), Samples::PICTURE);

        $package = $this->exporter->export(Samples::origin(), [new ItemRef('media', 'plan'), new ItemRef('media', 'copy')], 0, 10, 16);

        self::assertCount(2, $package->items());
        self::assertSame([['media:plan', \strlen(Samples::PICTURE)]], $this->source->read);
    }

    public function testAFileIsReadNoFurtherThanItsDeclaredSize(): void
    {
        $this->source->add(Samples::picture(), Samples::PICTURE.str_repeat('x', 1024));

        self::assertSame([hash('sha256', Samples::PICTURE) => Samples::PICTURE], $this->exporter->export(Samples::origin(), [new ItemRef('media', 'plan')], 0)->media());

        $this->source->unbounded = true;

        $this->expectExceptionObject(InvalidTransfer::because('The source site gave more bytes than the file of "media:plan" declares.'));

        $this->exporter->export(Samples::origin(), [new ItemRef('media', 'plan')], 0);
    }
}
