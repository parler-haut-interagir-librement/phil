<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Closure;
use Phil\Backup\Tests\Unit\Fixture\Vanishing;

/*
 * `scandir()` as `MediaArchive` calls it, steered by `Vanishing`, on the terms of `stat.php`: loaded before
 * `MediaArchive` lists anything, and steered only in a process of its own.
 */

/**
 * @param 0|1|2 $sorting_order
 *
 * @return list<string>|false
 */
function scandir(string $directory, int $sorting_order = \SCANDIR_SORT_ASCENDING): array|false
{
    if (Vanishing::$beforeScandir instanceof Closure) {
        (Vanishing::$beforeScandir)($directory);
    }

    // The global function, by its name: the namespace of this file would find this one again.
    $global = 'scandir';

    return @$global($directory, $sorting_order);
}
