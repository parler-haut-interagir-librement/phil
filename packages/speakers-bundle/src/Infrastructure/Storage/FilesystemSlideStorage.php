<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Storage;

use InvalidArgumentException;
use Override;
use Phil\SpeakersBundle\Application\Contract\SlideStorage;
use RuntimeException;

/**
 * Keeps the files of the slides in a directory of the server, which the web server does not serve.
 */
final readonly class FilesystemSlideStorage implements SlideStorage
{
    public function __construct(
        private string $directory,
    ) {
    }

    #[Override]
    public function write(string $key, string $path): void
    {
        $target = $this->path($key);
        $folder = \dirname($target);

        if (!is_dir($folder) && !@mkdir($folder, 0o750, true) && !is_dir($folder)) {
            throw new RuntimeException('The directory of the slides cannot be created.');
        }

        // Written beside, then renamed: a copy cut short is never read as the slides.
        $draft = $target.'.part';

        if (!@copy($path, $draft) || !@chmod($draft, 0o640) || !@rename($draft, $target)) {
            @unlink($draft);

            throw new RuntimeException('The file of the slides cannot be written.');
        }
    }

    #[Override]
    public function read(string $key): mixed
    {
        $path = $this->path($key);
        $stream = is_file($path) ? @fopen($path, 'r') : false;

        return false === $stream ? null : $stream;
    }

    #[Override]
    public function delete(string $key): void
    {
        $path = $this->path($key);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function path(string $key): string
    {
        if (1 !== preg_match('/^[0-9a-f-]{36}\/[0-9a-f-]{36}\.[a-z]{3,4}$/D', $key)) {
            throw new InvalidArgumentException('The key of the slides is not one of the bundle.');
        }

        return rtrim($this->directory, '/').'/'.$key;
    }
}
