<?php

declare(strict_types=1);

namespace Phil\GeoBundle\Infrastructure\MaxMind;

/*
 * A disk full after the first byte, for `DatabaseUpdater`: PHP looks a function up in the namespace of the call before
 * the global one, and keeps what it found, so this file is loaded in a process of its own.
 */
function file_put_contents(string $file, string $data): int
{
    $global = 'file_put_contents';

    return (int) $global($file, substr($data, 0, 1));
}
