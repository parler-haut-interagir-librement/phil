<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Contract;

/**
 * Where the audio files are kept. They are read from a local path, so that a player can ask for a part of one: a storage
 * elsewhere is mounted, or its public files are linked by their address.
 */
interface AudioStorage
{
    /**
     * Copies a file under a key the bundle made: `<uuid>/<uuid>.<extension>`.
     */
    public function write(string $key, string $path): void;

    /**
     * The path of the file; null when it is not there.
     */
    public function path(string $key): ?string;

    public function delete(string $key): void;
}
