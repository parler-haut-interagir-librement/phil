<?php

declare(strict_types=1);

namespace Phil\Backup\Encryption;

/**
 * The algorithm a backup file is encrypted with, its byte after the format version. A file whose byte names no case is
 * refused before any key is tried, so that a later algorithm — a hybrid post-quantum one — is added as a case
 * without a reader ever mistaking it for this one.
 */
enum BackupAlgorithm: int
{
    /** Libsodium's secret stream, XChaCha20-Poly1305, by chunks of 64 KiB. */
    case SecretStream = 1;

    /** The algorithm every file is written with. */
    public static function current(): self
    {
        return self::SecretStream;
    }
}
