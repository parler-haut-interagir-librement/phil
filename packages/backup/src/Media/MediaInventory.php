<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

/**
 * What a media archive holds against what was listed when it was written: the number of files archived, and the
 * archive paths of the files removed after their directory was listed, before they could be read, with those of the
 * directories removed before they could be listed, each ending with a slash. An archive written before manifests
 * existed has none, and nothing about the files that vanished is known of it.
 */
final readonly class MediaInventory
{
    /**
     * @param list<string> $vanished
     */
    public function __construct(
        public int $files,
        public array $vanished = [],
        public bool $manifest = true,
    ) {
    }

    /**
     * The files listed when the archive was written: those archived and those that vanished; 80 inventoried and one
     * removed in the meantime leaves 79 archived. A directory that vanished counts for nothing: its files were never
     * listed.
     */
    public function inventoried(): int
    {
        return $this->files + \count(array_filter($this->vanished, static fn (string $path): bool => !str_ends_with($path, '/')));
    }
}
