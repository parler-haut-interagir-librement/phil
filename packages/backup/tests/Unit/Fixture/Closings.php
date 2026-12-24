<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Fixture;

/**
 * A disk found full at the last moment: while `$refused` is true, the `fclose()` of `TarWriter` closes the file and
 * fails.
 */
final class Closings
{
    public static bool $refused = false;
}
