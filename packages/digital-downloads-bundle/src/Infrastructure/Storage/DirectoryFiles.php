<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Storage;

use Override;
use Phil\DigitalDownloads\Contract\FileReader;
use RuntimeException;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The files kept under one directory of the server, each at its storage key: `books/guide-1.pdf` is
 * `{directory}/books/guide-1.pdf`. A key that would leave the directory names no file.
 */
final readonly class DirectoryFiles implements FileReader
{
    public function __construct(
        private string $directory,
    ) {
    }

    /**
     * The path of the file of the key, for `BinaryFileResponse`.
     *
     * @throws RuntimeException when the directory holds no file under the key
     */
    public function path(string $key): string
    {
        $root = realpath($this->directory);
        $path = realpath($this->directory.'/'.$key);

        if (false === $root || false === $path || !str_starts_with($path, $root.\DIRECTORY_SEPARATOR) || !is_file($path)) {
            throw new RuntimeException(\sprintf('The directory of the downloads holds no file under the key "%s".', $key));
        }

        return $path;
    }

    /**
     * @throws IOException when the file cannot be read
     */
    #[Override]
    public function read(string $key): string
    {
        return new Filesystem()->readFile($this->path($key));
    }
}
