<?php

declare(strict_types=1);

namespace Phil\DigitalSignage;

use DateTimeImmutable;

/**
 * @internal
 */
final class Instants
{
    /**
     * The earliest of the instants strictly after $now: the next time a screen's content changes.
     *
     * @param iterable<?DateTimeImmutable> $instants
     */
    public static function firstAfter(iterable $instants, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $later = [];

        foreach ($instants as $instant) {
            if (null !== $instant && $instant > $now) {
                $later[] = $instant;
            }
        }

        return [] === $later ? null : min($later);
    }
}
