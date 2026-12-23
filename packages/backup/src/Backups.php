<?php

declare(strict_types=1);

namespace Phil\Backup;

use DateTimeImmutable;
use Phil\Backup\Database\DatabaseClient;
use Phil\Backup\Database\DatabaseIdentity;
use Phil\Backup\Encryption\BackupCipher;
use Phil\Backup\Encryption\BackupComponent;
use Phil\Backup\Encryption\BackupManifest;
use Phil\Backup\Exception\BackupFailed;
use Phil\Backup\Exception\InvalidBackupValue;
use Phil\Backup\Media\MediaArchive;
use Phil\Backup\Media\MediaInventory;
use Phil\Backup\Rotation\RotationPolicy;
use Phil\Backup\Storage\BackupDirectory;
use Phil\Backup\Storage\BackupSet;
use Throwable;

/**
 * The library in one object: creates a backup set of the database and its media, encrypted when a key is given,
 * rotates the sets, restores one, and tests that one restores.
 *
 * With a key, a set in clear is refused, whether it is found, restored or tested: anyone able to write to the
 * backup storage could have put it there, and nothing authenticates it. `allowUnencrypted` accepts it, for the sets
 * written before the key was given.
 *
 * Each encrypted file states, in its authenticated manifest, the random identifier of its set, its role and whether
 * the set holds a media archive: before anything is restored, a file in the place of another role, the files of two
 * sets put together, or a set whose media archive is gone are refused, since anyone able to write to the backup
 * storage can rename files. Files encrypted before manifests tell nothing of their set and are refused, unless
 * `requireSetManifest` is false: they are then read, never beside a file that has a manifest.
 *
 * A copy in clear exists only while it is encrypted, decrypted or tested, as a temporary file of the backup
 * directory readable by its owner alone, removed whatever happens. Every file of a set is readable by its owner alone
 * from the moment it exists, since a backup holds every person's data: it is written as a temporary file of the
 * directory, then given its name in one step.
 */
final readonly class Backups
{
    public function __construct(
        private DatabaseClient $client,
        private BackupDirectory $directory,
        private ?BackupCipher $cipher = null,
        private MediaArchive $media = new MediaArchive([]),
        private ?RotationPolicy $rotation = null,
        private bool $allowUnencrypted = false,
        private bool $requireSetManifest = true,
    ) {
    }

    public function client(): DatabaseClient
    {
        return $this->client;
    }

    public function directory(): BackupDirectory
    {
        return $this->directory;
    }

    /**
     * The set of the database file given, wherever it is, or the most recent set of the directory without a label;
     * null when the directory has none. With a key, a set in clear is refused, and never the most recent one, unless
     * sets in clear are allowed.
     */
    public function find(?string $file): ?BackupSet
    {
        if (null === $file) {
            return $this->directory->latest($this->client->extension(), $this->refusesClear() ? true : null);
        }

        $set = $this->directory->set($file, $this->client->extension());

        foreach ($set->files() as $part) {
            $this->accept($part);
        }

        return $set;
    }

    /**
     * Backs the database up, and the media directories unless told not to, into a new set; a set left half written
     * by a failure is removed, never a file another backup gave the same name in the meantime. The set gives the
     * inventory of its media archive, with the files removed while they were archived.
     */
    public function create(DateTimeImmutable $at, string $label = '', bool $media = true): BackupSet
    {
        $stem = $this->directory->newStem($this->client->identity()->name, $at, $label);
        $suffix = $this->cipher instanceof BackupCipher ? '.'.BackupCipher::EXTENSION : '';
        $archive = $media && !$this->media->isEmpty() ? $this->directory->file($stem.'.'.BackupDirectory::MEDIA.$suffix) : null;
        $database = $this->directory->file($stem.'.'.$this->client->extension().$suffix);
        $inventory = null;
        $manifest = BackupManifest::create(null !== $archive);

        $this->seal($database, $this->client->backup(...), $manifest);

        try {
            if (null !== $archive) {
                $this->seal($archive, function (string $file) use (&$inventory): void {
                    $inventory = $this->media->write($file);
                }, $manifest->of(BackupComponent::Media));
            }
        } catch (Throwable $throwable) {
            unlink($database);

            throw $throwable;
        }

        return new BackupSet($stem, $at, $label, $database, $archive, mediaInventory: $inventory);
    }

    /**
     * Removes the sets the rotation has expired, and gives them back; none without a rotation.
     *
     * @return list<BackupSet>
     */
    public function prune(): array
    {
        $expired = $this->rotation?->expired($this->directory->sets($this->client->extension())) ?? [];

        foreach ($expired as $set) {
            $this->directory->remove($set);
        }

        return $expired;
    }

    /**
     * Removes the sets of the label but the `keep` most recent ones, and gives them back, oldest first: the copies
     * taken before each restore, which rotation never touches, are bounded this way.
     *
     * @return list<BackupSet>
     */
    public function keepLatest(string $label, int $keep): array
    {
        if ('' === $label || $keep < 1) {
            throw InvalidBackupValue::because('The sets kept by label are those of a label, at least one of them.');
        }

        $expired = \array_slice($this->directory->labelled($this->client->extension(), $label), 0, -$keep);

        foreach ($expired as $set) {
            $this->directory->remove($set);
        }

        return $expired;
    }

    /**
     * Replaces the database's content with the set, then writes its media files, unless told not to; the media
     * archive is read whole and compared with its manifest, and the files of the set with each other, before the
     * database is touched. With `prune`, the files of the media directories that the archive does not hold are then
     * removed, so that each directory is left as it was backed up.
     *
     * Whether the restore may happen is the caller's decision, through `RestoreGuard`.
     */
    public function restore(BackupSet $set, bool $media = true, bool $prune = false): Restoration
    {
        if (!$media || null === $set->media) {
            $this->open($set->database, BackupComponent::Database, function (string $file, ?BackupManifest $manifest) use ($set, $media): void {
                if ($media) {
                    $this->pair($set, $manifest, null);
                }

                $this->client->restore($file);
            });

            return new Restoration(0, 0);
        }

        return $this->open($set->media, BackupComponent::Media, function (string $archive, ?BackupManifest $mediaManifest) use ($set, $prune): Restoration {
            $this->media->verify($archive);
            $this->open($set->database, BackupComponent::Database, function (string $file, ?BackupManifest $manifest) use ($set, $mediaManifest): void {
                $this->pair($set, $manifest, $mediaManifest);
                $this->client->restore($file);
            });

            return new Restoration($this->media->extract($archive), $prune ? $this->media->prune($archive) : 0);
        });
    }

    /**
     * Tests the set: decrypts every file, which authenticates it, reads the media archive whole, and restores the
     * database into a copy — a temporary file for SQLite, else the scratch database given — and checks it there.
     * Without a scratch database, a server database is not restored.
     */
    public function verify(BackupSet $set, ?string $scratch = null): Verification
    {
        $identity = $this->client->identity();
        $databaseManifest = null;

        $restored = $this->open($set->database, BackupComponent::Database, function (string $file, ?BackupManifest $manifest) use ($identity, $scratch, &$databaseManifest): ?DatabaseIdentity {
            $databaseManifest = $manifest;

            if ($identity->isFile()) {
                $copy = $this->directory->temporary();

                try {
                    return $this->test($this->client->withDatabase($copy), $file);
                } finally {
                    unlink($copy);
                }
            }

            if (null === $scratch) {
                return null;
            }

            if ($scratch === $identity->name) {
                throw BackupFailed::because(\sprintf('The restore test would replace the %s itself: give it a scratch database of its own.', $identity->describe()));
            }

            return $this->test($this->client->withDatabase($scratch), $file);
        });

        $inventory = null === $set->media ? null : $this->open($set->media, BackupComponent::Media, function (string $archive, ?BackupManifest $manifest) use ($set, $databaseManifest): MediaInventory {
            $this->pair($set, $databaseManifest, $manifest);

            return $this->media->verify($archive);
        });

        if (null === $set->media) {
            $this->pair($set, $databaseManifest, null);
        }

        return new Verification($restored, $inventory?->files, $inventory);
    }

    private function test(DatabaseClient $client, string $file): DatabaseIdentity
    {
        $client->restore($file);
        $client->check();

        return $client->identity();
    }

    /**
     * Writes the file through the writer into a temporary file of the directory, readable by its owner alone,
     * encrypting it on the way with the manifest of its set when there is a key, then gives it its name; the temporary
     * files never outlive it.
     *
     * @param callable(string): mixed $writer
     */
    private function seal(string $file, callable $writer, BackupManifest $manifest): void
    {
        $sealed = $this->directory->temporary();

        try {
            if ($this->cipher instanceof BackupCipher) {
                $clear = $this->directory->temporary();

                try {
                    $writer($clear);
                    $this->cipher->encrypt($clear, $sealed, $manifest);
                } finally {
                    unlink($clear);
                }
            } else {
                $writer($sealed);
            }

            $this->directory->publish($sealed, $file);
        } finally {
            if (is_file($sealed)) {
                unlink($sealed);
            }
        }
    }

    /**
     * Gives the file to the reader in clear, with the manifest of its set: as it is, without one, or decrypted into a
     * temporary file, once its manifest, when it has one, is found to give it the role it is read in.
     *
     * @template T
     *
     * @param callable(string, ?BackupManifest): T $reader
     *
     * @return T
     */
    private function open(string $file, BackupComponent $component, callable $reader): mixed
    {
        $this->accept($file);

        if (!BackupSet::isEncrypted($file)) {
            return $reader($file, null);
        }

        if (!$this->cipher instanceof BackupCipher) {
            throw BackupFailed::because(\sprintf('The backup %s is encrypted, and no backup key is given.', $file));
        }

        $clear = $this->directory->temporary();

        try {
            $manifest = $this->cipher->decrypt($file, $clear);

            if (!$manifest instanceof BackupManifest && $this->requireSetManifest) {
                throw BackupFailed::because(\sprintf('The backup %s has no manifest of its set, which nothing then tells apart from another: it was encrypted before manifests, and such files are refused unless they are allowed.', $file));
            }

            if ($manifest instanceof BackupManifest && $component !== $manifest->component) {
                throw BackupFailed::because(\sprintf('The backup %s is the %s of its set, not its %s: its files were renamed.', $file, $manifest->component->describe(), $component->describe()));
            }

            return $reader($clear, $manifest);
        } finally {
            unlink($clear);
        }
    }

    /**
     * Refuses the database file and the media archive, the latter null when the set has none, unless both have no
     * manifest or both have that of one set; and a set without its media archive when the database file says it had
     * one.
     */
    private function pair(BackupSet $set, ?BackupManifest $database, ?BackupManifest $media): void
    {
        if (null === $set->media) {
            if (true === $database?->withMedia) {
                throw BackupFailed::because(\sprintf('The media archive of the backup %s is missing: restore its database alone, without media, or find the archive.', $set->database));
            }

            return;
        }

        if (!$database instanceof BackupManifest && !$media instanceof BackupManifest) {
            return;
        }

        if (!$database instanceof BackupManifest || !$media instanceof BackupManifest || $database->set !== $media->set) {
            throw BackupFailed::because(\sprintf('The backup %s and the media archive %s are not of the same set.', $set->database, $set->media));
        }
    }

    /**
     * Whether a file in clear is refused: with a key, unless sets in clear are allowed.
     */
    private function refusesClear(): bool
    {
        return $this->cipher instanceof BackupCipher && !$this->allowUnencrypted;
    }

    private function accept(string $file): void
    {
        if ($this->refusesClear() && !BackupSet::isEncrypted($file)) {
            throw BackupFailed::because(\sprintf('The backup %s is in clear, and a backup key is given: sets in clear are refused unless they are allowed.', $file));
        }
    }
}
