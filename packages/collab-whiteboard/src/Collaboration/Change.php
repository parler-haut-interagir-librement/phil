<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

use Phil\CollabWhiteboard\Operation\Operation;

/**
 * An operation applied to a board, with the version it brought the board to.
 */
final readonly class Change
{
    public function __construct(
        public string $boardId,
        public int $version,
        public string $participantId,
        public Operation $operation,
    ) {
    }

    /**
     * @return array{type: 'change', version: int, by: string, operation: array<string, mixed>}
     */
    public function toArray(): array
    {
        return ['type' => 'change', 'version' => $this->version, 'by' => $this->participantId, 'operation' => $this->operation->toArray()];
    }
}
