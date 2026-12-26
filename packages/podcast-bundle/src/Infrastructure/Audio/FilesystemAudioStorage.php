<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Audio;

use InvalidArgumentException;
use Override;
use Phil\PodcastBundle\Application\Contract\AudioStorage;
use RuntimeException;

/**
 * Keeps the audio files in a directory of the server, which the web server does not serve.
 */
final readonly class FilesystemAudioStorage implements AudioStorage
{
    public function __construct(
        private string $directory,
    ) {
    }

    #[Override]
    public function write(string $key, string $path): void
    {
        $target = $this->target($key);
        $folder = \dirname($target);

        @mkdir($folder, 0o750, true);

        if (!is_dir($folder)) {
            throw new RuntimeException('The directory of the audio files cannot be created.');
        }

        // Written beside, then renamed: a copy cut short is never served.
        $draft = $target.'.part';

        if (!@copy($path, $draft) || !@chmod($draft, 0o640) || !@rename($draft, $target)) {
            @unlink($draft);

            throw new RuntimeException('The audio file cannot be written.');
        }
    }

    #[Override]
    public function path(string $key): ?string
    {
        $path = $this->target($key);

        return is_file($path) && is_readable($path) ? $path : null;
    }

    #[Override]
    public function delete(string $key): void
    {
        $path = $this->target($key);

        if (is_file($path)) {
            @unlink($path);
            // Left in place while another file is in it.
            @rmdir(\dirname($path));
        }
    }

    private function target(string $key): string
    {
        if (1 !== preg_match('/^[0-9a-f-]{36}\/[0-9a-f-]{36}\.[a-z0-9]{3,4}$/D', $key)) {
            throw new InvalidArgumentException('The key of the audio file is not one of the bundle.');
        }

        return rtrim($this->directory, '/').'/'.$key;
    }
}
