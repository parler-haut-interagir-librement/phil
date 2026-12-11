<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use FilesystemIterator;
use JsonException;
use Override;
use Phil\DocumentPreview\Exception\PreviewFailed;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Previews kept on disk, beside the media library or under it: `<root>/<media>/<key>/`, holding `manifest.json` and
 * the preview's files. A web server may serve the directory as it is; pathOf() gives a file's path for a streamed
 * response.
 */
final readonly class FilesystemPreviewStore implements PreviewStore
{
    private const string MANIFEST = 'manifest.json';

    private string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim($root, '/');
    }

    #[Override]
    public function find(PreviewKey $key): ?StoredPreview
    {
        $manifest = $this->directory($key).'/'.self::MANIFEST;
        if (!is_file($manifest)) {
            return null;
        }
        try {
            $data = json_decode((string) file_get_contents($manifest), true, 4, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw PreviewFailed::because(\sprintf('The preview "%s" of the media "%s" is damaged.', $key->name(), $key->mediaId), $jsonException);
        }

        return StoredPreview::fromArray($key, $data);
    }

    /**
     * The files are written to a directory of their own, then renamed into place in one step: a reader finds the whole
     * preview or none, even while another process makes the same one.
     */
    #[Override]
    public function save(PreviewKey $key, GeneratedPreview $preview): StoredPreview
    {
        $stored = StoredPreview::named($key, $preview);
        $final = $this->directory($key);
        $media = \dirname($final);
        $temporary = \sprintf('%s/.%s.%016x', $media, $key->name(), random_int(\PHP_INT_MIN, \PHP_INT_MAX));

        @mkdir($media, recursive: true);
        if (!is_dir($media)) {
            throw PreviewFailed::because(\sprintf('The directory "%s" cannot be created.', $media));
        }
        if (!@mkdir($temporary)) {
            throw PreviewFailed::because(\sprintf('The directory "%s" cannot be created.', $temporary));
        }
        $files = StoredPreview::files($preview) + [self::MANIFEST => json_encode($stored->toArray(), \JSON_THROW_ON_ERROR)];
        foreach ($files as $name => $bytes) {
            if (false === @file_put_contents($temporary.'/'.$name, $bytes)) {
                $this->remove($temporary);

                throw PreviewFailed::because(\sprintf('The file "%s" cannot be written.', $temporary.'/'.$name));
            }
        }
        if (!@rename($temporary, $final)) {
            $this->remove($temporary);

            return $this->find($key) ?? throw PreviewFailed::because(\sprintf('The preview "%s" cannot be moved into place.', $final));
        }

        return $stored;
    }

    #[Override]
    public function read(PreviewKey $key, string $name): string
    {
        $bytes = @file_get_contents($this->pathOf($key, $name));
        if (false === $bytes) {
            throw PreviewFailed::because(\sprintf('The file "%s" of the preview "%s" cannot be read.', $name, $key->name()));
        }

        return $bytes;
    }

    /**
     * The path of a file of a kept preview, for a response that streams it.
     *
     * @throws PreviewFailed when there is no such preview, or no such file in it
     */
    public function pathOf(PreviewKey $key, string $name): string
    {
        $preview = $this->find($key);
        // The manifest names every file; a name it does not hold, such as `../`, never reaches the disk.
        if (!$preview instanceof StoredPreview || !$preview->holds($name)) {
            throw PreviewFailed::because(\sprintf('The preview "%s" of the media "%s" holds no file "%s".', $key->name(), $key->mediaId, $name));
        }

        return $this->directory($key).'/'.$name;
    }

    #[Override]
    public function forget(string $mediaId): void
    {
        $directory = $this->root.'/'.PreviewKey::checkMediaId($mediaId);
        if (is_dir($directory) && !$this->remove($directory)) {
            throw PreviewFailed::because(\sprintf('The previews in "%s" cannot be removed.', $directory));
        }
    }

    private function directory(PreviewKey $key): string
    {
        return $this->root.'/'.$key->mediaId.'/'.$key->name();
    }

    /**
     * Whether the directory is gone: whatever could not be removed inside it keeps it there. A link is removed, never
     * followed.
     */
    private function remove(string $directory): bool
    {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            \assert($entry instanceof SplFileInfo);
            $entry->isDir() && !$entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        return @rmdir($directory);
    }
}
