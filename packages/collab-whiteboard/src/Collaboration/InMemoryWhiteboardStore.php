<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

/**
 * Boards kept for the time of a process: for tests, and for boards that need not outlive their session.
 */
final class InMemoryWhiteboardStore implements WhiteboardStore
{
    /** @var array<string, Whiteboard> */
    private array $boards = [];

    public function find(string $id): ?Whiteboard
    {
        return $this->boards[$id] ?? null;
    }

    public function save(Whiteboard $board): bool
    {
        if ($board->version !== ($this->boards[$board->id]->version ?? 0) + 1) {
            return false;
        }

        $this->boards[$board->id] = $board;

        return true;
    }
}
