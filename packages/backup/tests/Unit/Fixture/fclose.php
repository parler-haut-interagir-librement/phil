<?php

declare(strict_types=1);

namespace Phil\Backup\Media;

use Phil\Backup\Tests\Unit\Fixture\Closings;

/*
 * `fclose()` as `TarWriter` calls it, steered by `Closings`, on the terms of `stat.php`: loaded before `TarWriter`
 * closes anything, and steered only in a process of its own.
 */

/**
 * @param resource $stream
 */
function fclose(mixed $stream): bool
{
    // The global function, by its name: the namespace of this file would find this one again.
    $global = 'fclose';

    return $global($stream) && !Closings::$refused;
}
