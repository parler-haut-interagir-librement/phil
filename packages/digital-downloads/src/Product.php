<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use Phil\DigitalDownloads\Exception\InvalidDownload;

/**
 * What a sale or a giveaway grants: the files of a product, as the application's catalogue describes them now.
 *
 * Whether its PDF are stamped depends on how the product is handed out, unless the product says: a free product,
 * given against a confirmed address, is stamped by default, so that a copy shared further still names who asked for
 * it; a product for sale is not, so that a buyer gets the clean file they paid for.
 */
final readonly class Product
{
    /** Whether its PDF are stamped with the name or the address of the holder and the order or giveaway. */
    public bool $watermark;

    /**
     * @param string     $id        the application's identifier of the product
     * @param list<File> $files     each of its own identifier
     * @param bool|null  $watermark whether its PDF are stamped; `null` for the default of how it is handed out
     * @param bool       $free      whether it is given against a confirmed address, by `Giveaways`
     */
    public function __construct(
        public string $id,
        public array $files,
        ?bool $watermark = null,
        public bool $free = false,
    ) {
        Identifier::check($id, 'a product');
        $ids = array_map(static fn (File $file): string => $file->id, $files);

        if (\count(array_unique($ids)) !== \count($ids)) {
            throw InvalidDownload::because(\sprintf('Product %s has two files of the same identifier.', $id));
        }

        $this->watermark = $watermark ?? $free;
    }

    public function file(string $id): ?File
    {
        return array_find($this->files, static fn (File $file): bool => $id === $file->id);
    }

    /**
     * The files a sale or a giveaway made now grants: every file not withdrawn.
     *
     * @return list<string>
     */
    public function onSale(): array
    {
        return array_values(array_map(static fn (File $file): string => $file->id, array_filter($this->files, static fn (File $file): bool => !$file->withdrawn)));
    }
}
