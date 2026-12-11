<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Infrastructure\Filesystem;

use Override;
use Phil\CommerceProductTemplateBundle\Application\Port\ImageStore;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use RuntimeException;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * `ImageStore` in a directory: each path is a file under it. A path that could leave the directory is refused before
 * any file is touched, and an image is written to a temporary file then renamed, so a reader never sees half of it.
 * The directories it creates take `$directoryMode`, and each file `$fileMode` when one is given, before it is renamed;
 * an image written over a symbolic link replaces the link, not the file it points to.
 */
final readonly class DirectoryImageStore implements ImageStore
{
    public function __construct(
        private string $directory,
        private int $directoryMode = 0o775,
        private ?int $fileMode = null,
    ) {
    }

    #[Override]
    public function read(string $path): ?string
    {
        $file = $this->file($path);
        $bytes = is_file($file) ? @file_get_contents($file) : false;

        return false === $bytes ? null : $bytes;
    }

    #[Override]
    public function has(string $path): bool
    {
        return is_file($this->file($path));
    }

    #[Override]
    public function write(string $path, string $bytes): void
    {
        $file = $this->file($path);
        $filesystem = new Filesystem();

        try {
            // Another writer may create it at the same moment: whether it exists afterwards is what counts.
            $filesystem->mkdir(\dirname($file), $this->directoryMode);
        } catch (IOException $ioException) {
            throw new RuntimeException(\sprintf('The directory of the image %s cannot be created.', $path), previous: $ioException);
        }

        $temporary = null;

        try {
            // Created empty and readable by its owner only, so no one reads the bytes before they take their mode.
            $temporary = $filesystem->tempnam(\dirname($file), basename($file), '.tmp');
            $filesystem->appendToFile($temporary, $bytes);
            $filesystem->chmod($temporary, $this->fileMode ?? 0o666 & ~umask());
            $filesystem->rename($temporary, $file, true);
        } catch (IOException $ioException) {
            throw new RuntimeException(\sprintf('The image %s cannot be written.', $path), previous: $ioException);
        } finally {
            if (null !== $temporary) {
                $filesystem->remove($temporary);
            }
        }
    }

    /**
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    private function file(string $path): string
    {
        if (1 !== preg_match('#^(?!.*(?:^|/)\.{1,2}(?:/|$))[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$#D', $path) || \strlen($path) > 512) {
            throw InvalidValue::because(\sprintf('"%s" is not a path of the store of images.', $path));
        }

        return $this->directory.'/'.$path;
    }
}
