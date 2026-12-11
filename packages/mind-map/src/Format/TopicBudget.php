<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\MindMap;

/**
 * The topics a reader may still find: a file of a million lines is refused at its ten thousand and first topic, not
 * once all are in memory.
 *
 * @internal
 */
final class TopicBudget
{
    private int $left = MindMap::MAX_TOPICS;

    /**
     * @throws InvalidMindMap when the map would hold more topics than a map may
     */
    public function spend(): void
    {
        if (--$this->left < 0) {
            throw InvalidMindMap::because(\sprintf('a mind map holds at most %d topics', MindMap::MAX_TOPICS));
        }
    }
}
