<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Contract;

use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;

/**
 * A storage that also names the files of a folder, which the purge needs to find what an earlier version left under
 * names it no longer computes. Optional: without it, `MediaPurge` erases no stale variant.
 */
interface ListingMediaStorage extends MediaStorage
{
    /**
     * The names of the files directly in the folder of keys `$folder`, without their folder, in no order; none for a
     * folder that does not exist.
     *
     * @return list<string>
     *
     * @throws MediaStorageFailed when the storage fails
     * @throws InvalidMedia       when the key is refused
     */
    public function fileNames(string $folder): array;
}
