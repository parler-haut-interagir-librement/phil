<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

/**
 * Where the application keeps its boards: a table, a document store, a file per board.
 */
interface WhiteboardStore
{
    public function find(string $id): ?Whiteboard;

    /**
     * Keeps the board only if the stored version is still the one before it, an absent board counting as version 0:
     * two servers applying operations to the same board at once never lose one.
     *
     * @return bool false when the stored board changed in between
     */
    public function save(Whiteboard $board): bool;
}
