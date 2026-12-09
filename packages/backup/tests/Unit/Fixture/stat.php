<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Closure;
use Phil\Backup\Tests\Unit\Fixture\Vanishing;

/*
 * `stat()` as `MediaArchive` calls it, steered by `Vanishing`. PHP looks a function up in the namespace of the call
 * before the global one, and keeps what it found for every later call: this file is loaded before `MediaArchive`
 * writes anything, so the tests that steer `Vanishing` run in a process of their own.
 */

/**
 * @return array<int|string, int>|false
 */
function stat(string $filename): array|false
{
    if (Vanishing::$beforeStat instanceof Closure) {
        (Vanishing::$beforeStat)($filename);
    }

    // The global function, by its name: the namespace of this file would find this one again.
    $global = 'stat';
    $stat = @$global($filename);

    if (Vanishing::$afterStat instanceof Closure) {
        (Vanishing::$afterStat)($filename);
    }

    return $stat;
}
