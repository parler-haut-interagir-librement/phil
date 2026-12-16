<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Closure;
use Phil\Backup\Tests\Unit\Fixture\Chmods;

/*
 * `chmod()` as `MediaArchive` calls it, steered by `Chmods`, on the terms of `stat.php`: loaded before `MediaArchive`
 * restores anything, and steered only in a process of its own.
 */

function chmod(string $filename, int $permissions): bool
{
    if (Chmods::$before instanceof Closure) {
        (Chmods::$before)($filename, $permissions);
    }

    $result = Chmods::$instead instanceof Closure ? (Chmods::$instead)($filename, $permissions) : null;

    // The global function, by its name: the namespace of this file would find this one again.
    $global = 'chmod';

    return $result ?? $global($filename, $permissions);
}
