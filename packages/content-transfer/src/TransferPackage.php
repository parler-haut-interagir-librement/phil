<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use DateTimeImmutable;
use Phil\ContentTransfer\Exception\InvalidTransfer;

/**
 * What travels from one site to another: the source site, the moment of the export, the items chosen — the roots —,
 * every item the export followed from them, and the bytes of the media files, keyed by their SHA-256.
 *
 * Its parts agree, or it is refused: 1 to 10 000 items, each once; roots among them, each once; every address on the
 * source site, each held by one item; the bytes of every media file present and matching its size and SHA-256, and
 * no bytes that no file declares. A reference to an item the package does not hold is allowed: the target site may
 * already have it, or the link will be reported.
 */
final readonly class TransferPackage
{
    public const int FORMAT_VERSION = 1;

    public const int MAX_ITEMS = 10000;

    /**
     * @var non-empty-list<ItemRef>
     */
    public array $roots;

    /**
     * @var array<string, Item> by key
     */
    private array $items;

    /**
     * @var array<array-key, string> by SHA-256
     */
    private array $media;

    /**
     * @var array<string, string> the key of each item's address (see `Origin::keyOf()`), by item key
     */
    private array $addresses;

    /**
     * @param list<ItemRef>            $roots
     * @param list<Item>               $items
     * @param array<array-key, string> $media the bytes of the media files, keyed by their SHA-256
     */
    public function __construct(
        public Origin $origin,
        public DateTimeImmutable $exportedAt,
        array $roots,
        array $items,
        array $media = [],
    ) {
        if (\count($items) > self::MAX_ITEMS) {
            throw InvalidTransfer::because(\sprintf('A package holds %d items at most.', self::MAX_ITEMS));
        }

        $byKey = [];
        $addresses = [];
        $keys = [];
        $declared = [];
        $sums = [];

        foreach ($items as $item) {
            $key = $item->ref->key();

            if (isset($byKey[$key])) {
                throw InvalidTransfer::because(\sprintf('The package holds the item "%s" twice.', $key));
            }

            $byKey[$key] = $item;

            if (null !== $item->url) {
                $address = $origin->keyOf($item->url);

                if (null === $address) {
                    throw InvalidTransfer::because(\sprintf('The address of the item "%s" is not on the source site.', $key));
                }

                if (isset($addresses[$address])) {
                    throw InvalidTransfer::because(\sprintf('The items "%s" and "%s" have the same address.', $addresses[$address], $key));
                }

                $addresses[$address] = $key;
                $keys[$key] = $address;
            }

            if (null !== $item->file) {
                $sha256 = $item->file->sha256;
                $bytes = $media[$sha256] ?? null;

                // Thousands of items may share one large file: `MediaFile::matches()` would hash it for each.
                if (null === $bytes || \strlen($bytes) !== $item->file->size || !hash_equals($sha256, $sums[$sha256] ??= hash('sha256', $bytes))) {
                    throw InvalidTransfer::because(\sprintf('The bytes of the file of "%s" are missing or do not match its size and SHA-256.', $key));
                }

                $declared[$sha256] = $item;
            }
        }

        if ([] !== array_diff_key($media, $declared)) {
            throw InvalidTransfer::because('The package holds bytes that no media file declares.');
        }

        $rootKeys = [];

        foreach ($roots as $root) {
            if (!isset($byKey[$root->key()]) || isset($rootKeys[$root->key()])) {
                throw InvalidTransfer::because(\sprintf('The root "%s" is not an item of the package, or is given twice.', $root->key()));
            }

            $rootKeys[$root->key()] = $root;
        }

        if ([] === $roots) {
            throw InvalidTransfer::because('A package has one root at least.');
        }

        $this->roots = $roots;
        $this->items = $byKey;
        $this->media = $media;
        $this->addresses = $keys;
    }

    /**
     * The key of the item's address on the source site (see `Origin::keyOf()`), or null when it has none.
     */
    public function addressKeyOf(ItemRef $ref): ?string
    {
        return $this->addresses[$ref->key()] ?? null;
    }

    public function item(ItemRef $ref): ?Item
    {
        return $this->items[$ref->key()] ?? null;
    }

    /**
     * @return list<Item> in the order given
     */
    public function items(): array
    {
        return array_values($this->items);
    }

    public function isRoot(ItemRef $ref): bool
    {
        return array_any($this->roots, static fn (ItemRef $root): bool => $root->equals($ref));
    }

    /**
     * The bytes of an item's media file, or null when it has none.
     */
    public function bytesOf(Item $item): ?string
    {
        return $item->file instanceof MediaFile ? $this->media[$item->file->sha256] ?? null : (null);
    }

    /**
     * @return array<array-key, string> the bytes of the media files, keyed by their SHA-256
     */
    public function media(): array
    {
        return $this->media;
    }
}
