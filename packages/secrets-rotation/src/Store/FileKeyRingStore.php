<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Store;

use Phil\SecretsRotation\Contract\KeyRingStoreInterface;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\Exception\StorageFailure;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyRingDocument;
use Phil\SecretsRotation\SecretDefinition;

/**
 * The key rings as files of one directory, `<secret>.json`, readable by their owner only (0600).
 *
 * A save takes an exclusive lock on `<secret>.lock`, compares the stored revision with the one the ring was read at,
 * writes a temporary file beside the ring and renames it over: a reader sees the old ring or the new one, never half
 * of one. Keep the directory out of the web root and out of backups that others read.
 */
final readonly class FileKeyRingStore implements KeyRingStoreInterface
{
    private string $directory;

    public function __construct(string $directory)
    {
        if (!is_dir($directory)) {
            throw InvalidConfiguration::because(\sprintf('the key ring directory "%s" exists', $directory));
        }

        $this->directory = rtrim($directory, '/');
    }

    public function load(string $secret): ?KeyRing
    {
        $path = $this->path($secret, 'json');

        if (!is_file($path)) {
            return null;
        }

        $document = @file_get_contents($path, false, null, 0, KeyRingDocument::MAX_BYTES + 1);

        if (false === $document) {
            throw StorageFailure::because(\sprintf('the key ring of secret "%s" could not be read', $secret));
        }

        try {
            $ring = KeyRingDocument::decode($document);
        } catch (InvalidKeyRing $invalidKeyRing) {
            throw InvalidKeyRing::because(\sprintf('the key ring of secret "%s" does not read: %s', $secret, rtrim(lcfirst($invalidKeyRing->getMessage()), '.')));
        }

        if ($secret !== $ring->secret) {
            throw InvalidKeyRing::because(\sprintf('the file of secret "%s" holds the key ring of secret "%s"', $secret, $ring->secret));
        }

        return $ring;
    }

    public function save(KeyRing $ring): void
    {
        $document = KeyRingDocument::encode($ring);
        $lock = @fopen($this->path($ring->secret, 'lock'), 'c');

        if (false === $lock) {
            throw StorageFailure::because(\sprintf('the lock of secret "%s" could not be opened in "%s"', $ring->secret, $this->directory));
        }

        try {
            flock($lock, \LOCK_EX);
            $stored = $this->load($ring->secret);

            if (($stored->revision ?? 0) !== $ring->revision - 1) {
                throw StaleKeyRing::at($ring->secret, $ring->revision - 1, $stored?->revision);
            }

            $this->write($ring->secret, $document);
        } finally {
            flock($lock, \LOCK_UN);
            fclose($lock);
        }
    }

    private function write(string $secret, string $document): void
    {
        $temporary = $this->directory.'/.'.$secret.'.'.sodium_bin2hex(random_bytes(8)).'.tmp';
        $handle = @fopen($temporary, 'x');

        if (false === $handle) {
            throw StorageFailure::because(\sprintf('the key ring of secret "%s" could not be written in "%s"', $secret, $this->directory));
        }

        chmod($temporary, 0o600);
        $written = fwrite($handle, $document);
        fflush($handle);
        fsync($handle);
        fclose($handle);

        if (\strlen($document) !== $written || !@rename($temporary, $this->path($secret, 'json'))) {
            @unlink($temporary);

            throw StorageFailure::because(\sprintf('the key ring of secret "%s" could not be written in "%s"', $secret, $this->directory));
        }
    }

    private function path(string $secret, string $extension): string
    {
        SecretDefinition::checkName($secret);

        return $this->directory.'/'.$secret.'.'.$extension;
    }
}
