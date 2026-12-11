<?php

declare(strict_types=1);

namespace Phil\MindMap;

use Random\Randomizer;

/**
 * Ids drawn for topics and the edges laid out between them: 16 hex digits, as JSON Canvas nodes are named.
 *
 * @internal
 */
final class FreshId
{
    /**
     * @param array<string, mixed> $taken the ids in use, as keys
     */
    public static function draw(Randomizer $randomizer, array $taken): string
    {
        do {
            $id = sodium_bin2hex($randomizer->getBytes(8));
        } while (isset($taken[$id]));

        return $id;
    }
}
