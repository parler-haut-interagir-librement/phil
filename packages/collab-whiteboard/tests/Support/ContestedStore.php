<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Support;

use Phil\CollabWhiteboard\Collaboration\InMemoryWhiteboardStore;
use Phil\CollabWhiteboard\Collaboration\Whiteboard;
use Phil\CollabWhiteboard\Collaboration\WhiteboardStore;

/**
 * A store where another participant saves a stroke just before each of the first saves: the board changed in between.
 */
final class ContestedStore implements WhiteboardStore
{
    public int $saves = 0;

    public function __construct(
        private int $contested,
        public InMemoryWhiteboardStore $inner = new InMemoryWhiteboardStore(),
    ) {
    }

    public function find(string $id): ?Whiteboard
    {
        return $this->inner->find($id);
    }

    public function save(Whiteboard $board): bool
    {
        ++$this->saves;

        if ($this->contested > 0) {
            --$this->contested;
            $current = $this->inner->find($board->id) ?? new Whiteboard($board->id);
            $this->inner->save($current->next($current->scene->withStroke(Boards::stroke('other-'.$this->saves))));
        }

        return $this->inner->save($board);
    }
}
