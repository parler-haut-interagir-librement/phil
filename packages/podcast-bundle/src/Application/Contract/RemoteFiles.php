<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Contract;

use Phil\PodcastBundle\Domain\Exception\InputRefused;

/**
 * Reads the files of a podcast that is imported. Their addresses come from another site: an implementation refuses those
 * of a private network, and bounds the time and the bytes of what it reads.
 */
interface RemoteFiles
{
    /**
     * The whole content of a small file: a feed, a transcript, chapters.
     *
     * @throws InputRefused when the address does not answer, or with more bytes
     */
    public function read(string $address, int $maxBytes): string;

    /**
     * The size of a file, as its host tells it; null when it does not.
     *
     * @throws InputRefused when the address does not answer
     */
    public function size(string $address): ?int;

    /**
     * Writes a file to a local path.
     *
     * @throws InputRefused when the address does not answer, or with more bytes
     */
    public function download(string $address, string $path, int $maxBytes): void;
}
