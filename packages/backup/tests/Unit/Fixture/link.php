<?php

declare(strict_types=1);

namespace Phil\Backup\Storage;

use Closure;
use Phil\Backup\Tests\Unit\Fixture\HardLinks;

/*
 * `link()`, `rename()` and `fsync()` as `BackupDirectory` calls them, steered by `HardLinks`. PHP looks a function up in the
 * namespace of the call before the global one, and keeps what it found for every later call: this file is loaded
 * before `BackupDirectory` publishes anything, so the tests that steer `HardLinks` run in a process of their own.
 */
function link(string $target, string $link): bool
{
    if (!HardLinks::$refused) {
        // The global function, by its name: the namespace of this file would find this one again.
        $global = 'link';

        return $global($target, $link);
    }

    if (HardLinks::$beforeRefusal instanceof Closure) {
        (HardLinks::$beforeRefusal)($link);
    }

    return false;
}

function rename(string $from, string $to): bool
{
    $before = HardLinks::$beforeRename;
    HardLinks::$beforeRename = null;

    if ($before instanceof Closure) {
        $before($to);
    }

    $global = 'rename';

    return $global($from, $to);
}

/**
 * @param resource $stream
 */
function fsync(mixed $stream): bool
{
    $path = stream_get_meta_data($stream)['uri'] ?? '';
    clearstatcache();
    HardLinks::$syncs[] = [$path, file_exists(HardLinks::$watched)];

    if (HardLinks::$unsynced instanceof Closure && (HardLinks::$unsynced)($path)) {
        return false;
    }

    $global = 'fsync';

    return $global($stream);
}
