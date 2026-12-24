<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Filesystem;

use Closure;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\Filesystem\Fixture\ArchiveFiles;

/*
 * The functions `ArchiveFiles` steers. PHP looks a function up in the namespace of the call before the global one, and
 * keeps what it found: this file is loaded before `EncryptedExportArchive` writes anything, so the tests that use it
 * run in a process of their own.
 */

function rename(string $from, string $to): bool
{
    // The global function, by its name: the namespace of this file would find this one again.
    $global = 'rename';

    return (ArchiveFiles::$rename instanceof Closure ? (ArchiveFiles::$rename)($from, $to) : null) ?? $global($from, $to);
}

function file_put_contents(string $file, string $data): int|false
{
    $global = 'file_put_contents';

    return (ArchiveFiles::$write instanceof Closure ? (ArchiveFiles::$write)($file) : null) ?? $global($file, $data);
}

/**
 * @param resource $stream
 */
function fwrite(mixed $stream, string $data): int|false
{
    $global = 'fwrite';

    return (ArchiveFiles::$append instanceof Closure ? (ArchiveFiles::$append)($data) : null) ?? $global($stream, $data);
}

/**
 * @return resource|false
 */
function fopen(string $file, string $mode)
{
    $global = 'fopen';

    return (ArchiveFiles::$open instanceof Closure ? (ArchiveFiles::$open)($file) : null) ?? $global($file, $mode);
}

/**
 * @param resource $stream
 */
function fclose(mixed $stream): bool
{
    $global = 'fclose';
    $closed = $global($stream);

    return (ArchiveFiles::$close instanceof Closure ? (ArchiveFiles::$close)() : null) ?? $closed;
}
