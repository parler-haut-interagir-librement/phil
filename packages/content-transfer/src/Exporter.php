<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Psr\Clock\ClockInterface;

/**
 * Builds a package on the source site: the roots chosen, then the items they point to, level by level, to the depth
 * asked — 3 by default, 10 at most; 0 exports the roots alone —, each once, with the bytes of their media files.
 *
 * A root the source site does not give is refused; a reference it does not give is left out, and the import treats
 * it as one the package does not hold. The export stops, refused, past its item limit, 10 000 by default, or past its
 * byte budget, 64 MiB by default: the media files in base 64, as the document carries them, each counted before it is
 * read, and read no further than the size it declares.
 */
final readonly class Exporter
{
    public const int MAX_DEPTH = 10;

    public function __construct(
        private SourceSiteInterface $source,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<ItemRef> $roots
     * @param int           $maxBytes the budget of the media files in base 64: the target site reads a package of
     *                                `PackageJson::MAX_BYTES` at most by default
     */
    public function export(Origin $origin, array $roots, int $depth = 3, int $maxItems = TransferPackage::MAX_ITEMS, int $maxBytes = PackageJson::MAX_BYTES): TransferPackage
    {
        $this->checkBounds($depth, $maxItems, $maxBytes);

        /** @var list<array{ItemRef, int}> $queue */
        $queue = [];
        $seen = [];
        $unique = [];

        foreach ($roots as $root) {
            if (!isset($seen[$root->key()])) {
                $seen[$root->key()] = $root;
                $queue[] = [$root, 0];
                $unique[] = $root;
            }
        }

        $items = [];
        $media = [];
        $encoded = 0;

        for ($i = 0; $i < \count($queue); ++$i) {
            [$ref, $level] = $queue[$i];
            $item = $this->load($ref, 0 === $level);

            if (!$item instanceof Item) {
                continue;
            }

            if (\count($items) === $maxItems) {
                throw InvalidTransfer::because(\sprintf('The export holds more than %d items.', $maxItems));
            }

            $items[] = $item;

            if ($item->file instanceof MediaFile && !isset($media[$item->file->sha256])) {
                $encoded += 4 * intdiv($item->file->size + 2, 3);

                if ($encoded > $maxBytes) {
                    throw InvalidTransfer::because(\sprintf('The media files of the export are more than %d bytes in base 64.', $maxBytes));
                }

                $media[$item->file->sha256] = $this->bytesOf($item, $item->file);
            }

            if ($level < $depth) {
                foreach ($item->references as $next) {
                    if (!isset($seen[$next->key()])) {
                        $seen[$next->key()] = $next;
                        $queue[] = [$next, $level + 1];
                    }
                }
            }
        }

        return new TransferPackage($origin, $this->clock->now(), $unique, $items, $media);
    }

    private function checkBounds(int $depth, int $maxItems, int $maxBytes): void
    {
        if ($depth < 0 || $depth > self::MAX_DEPTH) {
            throw InvalidTransfer::because(\sprintf('An export follows references 0 to %d levels deep.', self::MAX_DEPTH));
        }

        if ($maxItems < 1 || $maxItems > TransferPackage::MAX_ITEMS) {
            throw InvalidTransfer::because(\sprintf('An export holds 1 to %d items.', TransferPackage::MAX_ITEMS));
        }

        if ($maxBytes < 1 || $maxBytes > PackageJson::MAX_BYTES) {
            throw InvalidTransfer::because(\sprintf('An export carries 1 to %d bytes of media files.', PackageJson::MAX_BYTES));
        }
    }

    /**
     * A source site that ignores the bound is stopped here, before its bytes are kept.
     */
    private function bytesOf(Item $item, MediaFile $file): string
    {
        $bytes = $this->source->bytesOf($item, $file->size);

        if (\strlen($bytes) > $file->size) {
            throw InvalidTransfer::because(\sprintf('The source site gave more bytes than the file of "%s" declares.', $item->ref->key()));
        }

        return $bytes;
    }

    private function load(ItemRef $ref, bool $root): ?Item
    {
        $item = $this->source->load($ref);

        if (!$item instanceof Item) {
            if ($root) {
                throw InvalidTransfer::because(\sprintf('The source site has no item "%s" to export.', $ref->key()));
            }

            return null;
        }

        if (!$item->ref->equals($ref)) {
            throw InvalidTransfer::because(\sprintf('The source site gave the item "%s" for "%s".', $item->ref->key(), $ref->key()));
        }

        return $item;
    }
}
