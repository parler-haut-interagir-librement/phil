<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Closure;
use Phil\Backup\Exception\BackupFailed;
use Phil\Backup\Exception\InvalidBackupValue;
use Throwable;

/**
 * The media files of an application — uploads, generated images, documents — kept beside its database backup as
 * one tar archive. Each directory is named, and its files are archived under its name: `uploads/2026/11/poster.jpg`.
 * The names, not the paths, tie an archive to the directories, so a backup restores on a machine whose directories
 * are elsewhere.
 *
 * Only directories and regular files are archived: a symbolic link, which could point anywhere, is left out. A
 * directory that does not exist yet is archived empty. A restore leaves the files the archive does not hold, unless
 * it prunes them.
 *
 * The archive ends with its manifest, `.phil-manifest`, a name no media directory can take: the SHA-256 of every file
 * by path, and the path of every file removed after its directory was listed, before it could be read. It is compared
 * with the files the archive holds before anything is restored, so that a file replaced by another of the same size,
 * or missing, is named with its reason. An archive written before manifests existed is read without one, unless the
 * manifest is required. A directory removed after its parent was listed, before it could be listed itself, is noted in
 * the manifest by its path and a trailing slash, as a file removed before it could be read is by its path.
 */
final readonly class MediaArchive
{
    /**
     * The permission bits a restored file may keep: never writable by other users, never setuid, setgid or sticky,
     * whatever the archive holds.
     */
    private const int RESTORED_MODE_MASK = 0o775;

    /**
     * @param array<string, string> $directories     each name to its directory
     * @param bool                  $requireManifest whether an archive written before manifests is refused: without
     *                                               one, a file replaced or removed since cannot be told
     * @param int                   $maxEntries      the most files and directories an archive holds, its manifest aside:
     *                                               each costs memory to verify, and an archive over it is neither
     *                                               written nor read
     */
    public function __construct(
        private array $directories,
        private bool $requireManifest = false,
        private int $maxEntries = 1_000_000,
    ) {
        if ($maxEntries < 1) {
            throw InvalidBackupValue::because('The most entries a media archive holds is at least 1.');
        }

        foreach (array_keys($directories) as $name) {
            if (1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $name)) {
                throw InvalidBackupValue::because(\sprintf('The media name "%s" holds characters other than letters, digits, "-" and "_".', $name));
            }
        }
    }

    public function isEmpty(): bool
    {
        return [] === $this->directories;
    }

    /**
     * Writes every directory to the archive, each directory followed by its entries sorted by name, so that the same
     * files give the same archive, then the manifest, and gives the inventory back. The tree is walked one directory
     * at a time, as it is written: only the names of the directories being walked are held in memory, never the whole
     * tree, and the manifest waits in a temporary stream. The archive is readable by its owner alone from the moment
     * it exists, and a failure leaves nothing behind.
     */
    public function write(string $file): MediaInventory
    {
        $writer = TarWriter::create($file);

        try {
            $inventory = $this->archive($writer);
        } catch (Throwable $throwable) {
            $writer->discard();

            throw $throwable;
        }

        return $inventory;
    }

    private function archive(TarWriter $writer): MediaInventory
    {
        $manifest = MediaManifest::create();
        $entries = 0;

        foreach ($this->directories as $name => $directory) {
            $this->count($entries);
            $writer->addDirectory($name, is_dir($directory) ? fileperms($directory) & 0o7777 : 0o755, is_dir($directory) ? (int) filemtime($directory) : 0);

            foreach (MediaTree::entries($directory) as $relative => $entry) {
                $path = $name.'/'.$relative;

                if (str_ends_with($relative, '/')) {
                    $manifest->add($path, null);

                    continue;
                }

                $this->count($entries);

                if ($entry->isDir()) {
                    $writer->addDirectory($path, (int) $entry->getPerms(), (int) $entry->getMTime());

                    continue;
                }

                $stat = @stat($entry->getPathname());
                $manifest->add($path, false === $stat ? null : $writer->addFile($path, $entry->getPathname(), $stat['mode'], $stat['mtime']));
            }
        }

        $inventory = $manifest->addTo($writer);
        $writer->close();

        return $inventory;
    }

    /**
     * Reads the archive whole, checking every header and every path, without writing anything, compares its files
     * with its manifest, and gives the inventory back. A path the archive holds twice — two files, two directories,
     * or a file and a directory of the same place — is refused: `TarWriter` never writes one, and a restore would leave
     * whichever came last. So is an entry after the manifest, and any file missing, added or changed against it, each
     * named with its reason. Each path read is kept as a 16-byte digest, with the SHA-256 of a file, until the end, so
     * the memory grows with the number of entries, not their names.
     */
    public function verify(string $file): MediaInventory
    {
        return $this->check($file, new TarReader($file));
    }

    private function check(string $file, TarReader $reader): MediaInventory
    {
        $files = 0;
        $entries = 0;
        $seen = [];
        $digests = [];
        $compared = null;

        $reader->read(function (TarEntry $entry, Closure $copy, Closure $digest) use ($file, &$files, &$entries, &$seen, &$digests, &$compared): void {
            if (null !== $compared) {
                throw BackupFailed::because(\sprintf('The media archive %s holds %s after its manifest.', $file, rtrim($entry->name, '/')));
            }

            if (MediaManifest::NAME === $entry->name) {
                $compared = MediaManifest::compare($file, $copy, $digests);

                return;
            }

            $this->count($entries);
            [$base, $relative] = $this->target($entry->name);
            $key = hash('xxh128', $base."\0".$relative, true);

            if (isset($seen[$key])) {
                throw BackupFailed::because(\sprintf('The media archive holds %s twice.', rtrim($entry->name, '/')));
            }

            $seen[$key] = true;

            if (!$entry->directory) {
                $digests[MediaManifest::key($entry->name)] = $digest();
                ++$files;
            }
        });

        if (null === $compared) {
            return $this->requireManifest ? throw MediaManifest::required($file) : new MediaInventory($files, [], false);
        }

        [$mismatches, $vanished] = $compared;
        $unlisted = array_filter($digests, \is_string(...));

        if ([] !== $unlisted) {
            $reader->read(static function (TarEntry $entry) use ($unlisted, &$mismatches): void {
                if (isset($unlisted[MediaManifest::key($entry->name)])) {
                    $mismatches[] = \sprintf('%s is not in the manifest', $entry->name);
                }
            });
        }

        return [] === $mismatches ? new MediaInventory($files, $vanished) : throw MediaManifest::mismatch($file, $mismatches);
    }

    /**
     * Writes the files of the archive into their directories, over the files of the same path, once the whole archive
     * is verified; files the archive does not hold are left. Gives the number of files back. The archive verified is the
     * one extracted, even when another file takes its place meanwhile.
     *
     * A file is written into a temporary file of its directory, readable by its owner alone, given its mode, which is
     * then checked, and only then its path, in one step: no other user reads it while it is written, even when its
     * mode is wider. A directory is created readable by its owner alone, then given its mode; one that exists is
     * narrowed to its mode, never widened.
     */
    public function extract(string $file): int
    {
        $reader = new TarReader($file);
        $this->check($file, $reader);
        $files = 0;

        $reader->read(function (TarEntry $entry, Closure $copy) use (&$files): void {
            if (MediaManifest::NAME === $entry->name) {
                return;
            }

            [$base, $relative] = $this->target($entry->name);
            $target = '' === $relative ? $base : $base.'/'.$relative;
            $parent = $entry->directory ? $target : \dirname($target);
            $created = !is_dir($parent);

            if ($created) {
                $this->confine($entry->name, $base, $this->existingAncestor($base, $parent));

                if (!@mkdir($parent, 0o700, true)) {
                    throw BackupFailed::because(\sprintf('The media directory %s cannot be created.', $parent));
                }
            }

            $this->confine($entry->name, $base, $parent);

            if ($entry->directory) {
                $this->restrict($target, $entry->mode, $created);

                return;
            }

            $this->publish($target, $entry, $copy);
            ++$files;
        });

        return $files;
    }

    /**
     * Removes what the media directories hold and the archive does not, once the whole archive is read: files,
     * links and special files, then the directories left empty. Only the directories the archive names are pruned,
     * a link is removed without being followed, and a directory the archive holds is kept even when empty. Gives the
     * number of entries removed, directories aside, back.
     */
    public function prune(string $file): int
    {
        $held = [];
        $entries = 0;

        new TarReader($file)->read(function (TarEntry $entry) use (&$held, &$entries): void {
            if (MediaManifest::NAME === $entry->name) {
                return;
            }

            $this->count($entries);
            [$base, $relative] = $this->target($entry->name);
            $held[$base][$relative] = true;
        });

        $removed = 0;

        foreach ($held as $base => $paths) {
            foreach (MediaTree::entries($base, true) as $relative => $entry) {
                if (isset($paths[$relative])) {
                    continue;
                }

                if (!$entry->isLink() && $entry->isDir()) {
                    if ([] === array_diff((array) scandir($entry->getPathname()), ['.', '..'])) {
                        rmdir($entry->getPathname());
                    }

                    continue;
                }

                unlink($entry->getPathname());
                ++$removed;
            }
        }

        return $removed;
    }

    private function count(int &$entries): void
    {
        if (++$entries > $this->maxEntries) {
            throw BackupFailed::because(\sprintf('The media archive holds more than %d files and directories, the most the configuration allows.', $this->maxEntries));
        }
    }

    /**
     * Gives a directory the mode it was archived with when it was just created, or narrows its group's and other
     * users' bits to that mode when it already existed: a restore never opens a directory wider than it is. Its owner
     * keeps every right, so that the restore writes what the directory holds.
     */
    private function restrict(string $directory, int $mode, bool $created): void
    {
        clearstatcache(true, $directory);
        $current = fileperms($directory) & 0o7777;
        $wanted = $created ? ($mode & self::RESTORED_MODE_MASK) | 0o700 : $current & ~(0o077 & ~$mode);

        if ($wanted !== $current && !@chmod($directory, $wanted)) {
            throw BackupFailed::because(\sprintf('The media directory %s cannot be given its mode %04o.', $directory, $wanted));
        }
    }

    /**
     * Copies the entry into a temporary file of the target's directory, created readable by its owner alone, gives
     * it its mode and modification time, checks the mode, then renames it to the target, replacing a file or a link of
     * that name. The temporary file never outlives a failure.
     *
     * @param Closure(string|resource): void $copy
     */
    private function publish(string $target, TarEntry $entry, Closure $copy): void
    {
        $directory = (string) realpath(\dirname($target));
        // tempnam() falls back to the system's directory when it cannot write in this one: a file elsewhere is refused.
        $temporary = @tempnam($directory, '.phil-media-');

        if (false === $temporary || \dirname($temporary) !== $directory) {
            if (\is_string($temporary)) {
                unlink($temporary);
            }

            throw BackupFailed::because(\sprintf('The media file %s cannot be written.', $target));
        }

        try {
            $out = @fopen($temporary, 'w');

            if (false === $out) {
                throw BackupFailed::because(\sprintf('The media file %s cannot be written.', $target));
            }

            $copy($out);
            fclose($out);

            $mode = $entry->mode & self::RESTORED_MODE_MASK;
            @chmod($temporary, $mode);
            clearstatcache(true, $temporary);

            // Windows keeps no permission bits to check.
            if ('Windows' !== \PHP_OS_FAMILY && (fileperms($temporary) & 0o7777) !== $mode) {
                throw BackupFailed::because(\sprintf('The media file %s cannot be given its mode %04o.', $target, $mode));
            }

            touch($temporary, $entry->modified);

            if (!@rename($temporary, $target)) {
                throw BackupFailed::because(\sprintf('The media file %s cannot be written.', $target));
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * Refuses the path when the directory, resolved through its links, is not the media directory or inside it. The
     * media directory itself, not created yet, is its own place.
     */
    private function confine(string $path, string $base, string $directory): void
    {
        if ($directory === $base && !file_exists($base)) {
            return;
        }

        $real = realpath($directory);
        $root = realpath($base);

        if (false === $real || false === $root || ($real !== $root && !str_starts_with($real, $root.\DIRECTORY_SEPARATOR))) {
            throw BackupFailed::because(\sprintf('The media path %s leads out of its directory through a link.', $path));
        }
    }

    /**
     * The nearest directory above the parent, or the parent itself, that exists, stopping at the media directory: the
     * directory a creation would start from.
     */
    private function existingAncestor(string $base, string $parent): string
    {
        while ($parent !== $base && !file_exists($parent)) {
            $parent = \dirname($parent);
        }

        return $parent;
    }

    /**
     * The directory and the path inside it that an archive path stands for; a path naming no configured directory,
     * or holding an empty, `.` or `..` segment, a backslash or a drive letter, is refused: none of them stands for
     * the same place on every system.
     *
     * @return array{string, string}
     */
    private function target(string $path): array
    {
        $segments = explode('/', rtrim($path, '/'));
        $name = array_shift($segments);

        foreach ($segments as $segment) {
            if ('' === $segment || '.' === $segment || '..' === $segment || str_contains($segment, '\\') || 1 === preg_match('/^[A-Za-z]:/', $segment)) {
                throw BackupFailed::because(\sprintf('The media path %s is not a plain relative path.', $path));
            }
        }

        if (!isset($this->directories[$name])) {
            throw BackupFailed::because(\sprintf('The archive holds media of "%s", which the configuration does not name.', $name));
        }

        return [$this->directories[$name], implode('/', $segments)];
    }
}
