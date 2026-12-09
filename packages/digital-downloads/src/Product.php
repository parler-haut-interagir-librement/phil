<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * What a sale grants: the files of a product, as the application's catalogue describes them now. Whether its PDF are
 * stamped with the buyer's name is chosen per product, and off unless chosen.
 */
final readonly class Product
{
    /**
     * @param string     $id        the application's identifier of the product
     * @param list<File> $files     each of its own identifier
     * @param bool       $watermark whether its PDF are stamped with the buyer's name and order number
     */
    public function __construct(
        public string $id,
        public array $files,
        public bool $watermark = false,
    ) {
        Identifier::check($id, 'a product');
        $ids = array_map(static fn (File $file): string => $file->id, $files);

        if (\count(array_unique($ids)) !== \count($ids)) {
            throw InvalidDownload::because(\sprintf('Product %s has two files of the same identifier.', $id));
        }
    }

    public function file(string $id): ?File
    {
        return array_find($this->files, static fn (File $file): bool => $id === $file->id);
    }

    /**
     * The files a sale made now grants: every file not withdrawn.
     *
     * @return list<string>
     */
    public function onSale(): array
    {
        return array_values(array_map(static fn (File $file): string => $file->id, array_filter($this->files, static fn (File $file): bool => !$file->withdrawn)));
    }
}
