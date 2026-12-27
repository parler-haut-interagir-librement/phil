<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

/**
 * The place a page of a list starts at.
 *
 * @internal
 */
final class ListPlace
{
    private function __construct()
    {
    }

    /**
     * The place asked for; the start of the last page when it is after the end.
     */
    public static function of(int $asked, int $count, int $size): int
    {
        return max(0, min($asked, intdiv($count - 1, $size) * $size));
    }
}
