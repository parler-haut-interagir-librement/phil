<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use DateTimeImmutable;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Tests\Unit\Fixture\Samples;
use Phil\ContentTransfer\TransferPackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TransferPackage::class)]
final class TransferPackageTest extends TestCase
{
    public function testAPackageHoldsItsItemsAndTheirBytes(): void
    {
        $package = Samples::package();

        self::assertSame('site.example', $package->origin->id);
        self::assertSame('2026-12-05T10:00:00+00:00', $package->exportedAt->format(\DATE_ATOM));
        self::assertEquals([new ItemRef('page', '1')], $package->roots);
        self::assertSame(['page:1', 'media:plan', 'author:ana', 'page:2'], array_map(static fn (Item $item): string => $item->ref->key(), $package->items()));
        self::assertEquals(Samples::author(), $package->item(new ItemRef('author', 'ana')));
        self::assertNull($package->item(new ItemRef('author', 'bob')));
        self::assertTrue($package->isRoot(new ItemRef('page', '1')));
        self::assertFalse($package->isRoot(new ItemRef('page', '2')));
        self::assertSame(Samples::PICTURE, $package->bytesOf(Samples::picture()));
        self::assertNull($package->bytesOf(Samples::author()));
        self::assertNull($package->bytesOf(new Item(new ItemRef('media', 'x'), [], [], null, MediaFile::of('x.png', 'image/png', 'other'))));
        self::assertSame([hash('sha256', Samples::PICTURE) => Samples::PICTURE], $package->media());
        self::assertSame('https://site.example/media/plan.png', $package->addressKeyOf(new ItemRef('media', 'plan')));
        self::assertNull($package->addressKeyOf(new ItemRef('author', 'ana')));
        self::assertNull($package->addressKeyOf(new ItemRef('author', 'bob')));
    }

    public function testTwoRootsAndTwoItemsSharingAFile(): void
    {
        $file = MediaFile::of('a.png', 'image/png', 'a');
        $package = new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('media', '1'), new ItemRef('media', '2')], [
            new Item(new ItemRef('media', '1'), [], [], null, $file),
            new Item(new ItemRef('media', '2'), [], [], null, $file),
        ], [$file->sha256 => 'a']);

        self::assertTrue($package->isRoot(new ItemRef('media', '2')));
        self::assertCount(2, $package->roots);
    }

    public function testAFileSharedByManyItemsIsHashedOnce(): void
    {
        $bytes = str_repeat('a', 8 * 1024 * 1024);
        $file = MediaFile::of('a.png', 'image/png', $bytes);
        $package = static function (int $count) use ($file, $bytes): float {
            $items = array_map(static fn (int $i): Item => new Item(new ItemRef('media', (string) $i), [], [], null, $file), range(1, $count));
            $start = hrtime(true);
            new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [$items[0]->ref], $items, [$file->sha256 => $bytes]);

            return (hrtime(true) - $start) / 1e6;
        };

        self::assertLessThan(20 * min($package(1), $package(1), $package(1)), $package(200));
    }

    /**
     * @return iterable<string, array{list<ItemRef>, list<Item>, array<string, string>, string}>
     */
    public static function badPackages(): iterable
    {
        $page = new Item(new ItemRef('page', '1'));
        $root = [new ItemRef('page', '1')];
        $file = MediaFile::of('a.png', 'image/png', 'a');
        $media = new Item(new ItemRef('page', '1'), [], [], null, $file);

        yield 'no root' => [[], [$page], [], 'A package has one root at least.'];
        yield 'a root not held' => [[new ItemRef('page', '2')], [$page], [], 'The root "page:2" is not an item of the package, or is given twice.'];
        yield 'a root twice' => [[...$root, ...$root], [$page], [], 'The root "page:1" is not an item of the package, or is given twice.'];
        yield 'an item twice' => [$root, [$page, $page], [], 'The package holds the item "page:1" twice.'];
        yield 'an address elsewhere' => [$root, [new Item(new ItemRef('page', '1'), [], [], 'https://autre.example/p/1')], [], 'The address of the item "page:1" is not on the source site.'];
        yield 'an address twice' => [$root, [new Item(new ItemRef('page', '1'), [], [], 'https://site.example/p/1'), new Item(new ItemRef('page', '2'), [], [], 'https://site.example/p/1/')], [], 'The items "page:1" and "page:2" have the same address.'];
        yield 'missing bytes' => [$root, [$media], [], 'The bytes of the file of "page:1" are missing or do not match its size and SHA-256.'];
        yield 'other bytes' => [$root, [$media], [$file->sha256 => 'b'], 'The bytes of the file of "page:1" are missing'];
        yield 'another size' => [$root, [new Item(new ItemRef('page', '1'), [], [], null, new MediaFile('a.png', 'image/png', 2, $file->sha256))], [$file->sha256 => 'a'], 'The bytes of the file of "page:1" are missing'];
        yield 'bytes no file declares' => [$root, [$page], [hash('sha256', 'a') => 'a'], 'The package holds bytes that no media file declares.'];
        yield 'more bytes than files' => [$root, [$media], [$file->sha256 => 'a', hash('sha256', 'b') => 'b'], 'The package holds bytes that no media file declares.'];
    }

    /**
     * @param list<ItemRef>         $roots
     * @param list<Item>            $items
     * @param array<string, string> $media
     */
    #[DataProvider('badPackages')]
    public function testAPackageWhosePartsDisagreeIsRefused(array $roots, array $items, array $media, string $message): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains($message);

        new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), $roots, $items, $media);
    }

    public function testAPackageHoldsTenThousandItemsAtMost(): void
    {
        $items = array_map(static fn (int $i): Item => new Item(new ItemRef('page', (string) $i)), range(1, 10000));
        self::assertCount(10000, new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], $items)->items());

        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('A package holds 10000 items at most.');

        new TransferPackage(Samples::origin(), new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [new ItemRef('page', '1')], [...$items, new Item(new ItemRef('page', '0'))]);
    }
}
