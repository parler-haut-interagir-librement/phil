<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Contract;

use RuntimeException;

/**
 * Where the files of the slides are kept, away from the public directory: the slides a speaker keeps to themselves are
 * read through the bundle only. A key is `<uuid>/<uuid>.<extension>`.
 */
interface SlideStorage
{
    /**
     * Copies a local file under the key.
     *
     * @throws RuntimeException when it cannot be written
     */
    public function write(string $key, string $path): void;

    /**
     * @return resource|null a stream open for reading, `null` when there is no such file
     */
    public function read(string $key): mixed;

    /**
     * Deletes the file; one that is gone already is no error.
     */
    public function delete(string $key): void;
}
