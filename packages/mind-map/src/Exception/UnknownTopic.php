<?php

declare(strict_types=1);

namespace Phil\MindMap\Exception;

use OutOfBoundsException;

/**
 * A change names a topic the mind map lacks: another writer removed it, or the id was never there.
 */
final class UnknownTopic extends OutOfBoundsException implements MindMapException
{
    public function __construct(
        public readonly string $id,
    ) {
        parent::__construct(\sprintf('The mind map has no topic "%s".', $id));
    }
}
