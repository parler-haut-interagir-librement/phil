<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;

/**
 * Where files are kept, by key: `originals/{id}/{version}/{name}`, `formats/{id}/…`. A storage throws `MediaStorageFailed` for
 * a failure, to be tried again later, and returns `null` only for a file that is not there.
 */
interface MediaStorage
{
    public function write(string $key, string $contents): void;

    /**
     * The file's contents, or `null` when there is none.
     *
     * @throws MediaStorageFailed when the storage fails
     */
    public function read(string $key): ?string;

    /**
     * Deletes every file whose key starts so.
     */
    public function deletePrefix(string $prefix): void;
}
