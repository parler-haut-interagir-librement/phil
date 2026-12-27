<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;

/**
 * One item as the manifest declares it, with the files that hold its fields, its Markdown and its media.
 *
 * @internal
 */
final readonly class ManifestItem
{
    /**
     * @param list<ItemRef> $references
     */
    public function __construct(
        public ItemRef $ref,
        public ?string $url,
        public array $references,
        public string $data,
        public ?string $markdown,
        public ?MediaFile $file,
        public ?string $media,
    ) {
    }
}
