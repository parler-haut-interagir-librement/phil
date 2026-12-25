<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

use Phil\MediaBundle\Tests\Unit\Fixtures\Growing;

/*
 * `filesize()` as `MediaLibrary` calls it, steered by `Growing`: PHP keeps the function it found at the first call, so
 * it is loaded before any, in a process of its own.
 */
function filesize(string $filename): int|false
{
    return Growing::$size ?? \filesize($filename);
}
