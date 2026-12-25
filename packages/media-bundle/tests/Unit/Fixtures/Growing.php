<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

/**
 * A file another process still writes: while `$size` is set, the `filesize()` of `MediaLibrary` gives it, whatever the
 * file holds.
 */
final class Growing
{
    public static ?int $size = null;
}

// A function is not autoloaded: the double of `filesize()` comes with the class that steers it.
require_once __DIR__.'/filesize.php';
