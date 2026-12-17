<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Store;

use Phil\SecretsRotation\Exception\StorageFailure;
use Phil\SecretsRotation\Store\FileKeyRingStore;

/**
 * The file store of the configured directory, which is created on first use, readable by its owner only: a fresh
 * deployment needs no step of its own before `phil:secrets-rotation:advance`.
 */
final class KeyRingDirectory
{
    private const int OWNER_ONLY = 0o700;

    /**
     * @throws StorageFailure when the directory is missing and cannot be created
     */
    public static function open(string $directory): FileKeyRingStore
    {
        if (!is_dir($directory) && !@mkdir($directory, self::OWNER_ONLY, true)) {
            throw StorageFailure::because(\sprintf('the key ring directory "%s" could not be created', $directory));
        }

        return new FileKeyRingStore($directory);
    }
}
