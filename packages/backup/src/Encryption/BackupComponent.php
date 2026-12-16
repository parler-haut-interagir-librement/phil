<?php

declare(strict_types=1);

namespace Phil\Backup\Encryption;

/**
 * The role of an encrypted file within its set, as its manifest states it.
 */
enum BackupComponent: int
{
    case Database = 1;
    case Media = 2;

    public function describe(): string
    {
        return match ($this) {
            self::Database => 'database file',
            self::Media => 'media archive',
        };
    }
}
