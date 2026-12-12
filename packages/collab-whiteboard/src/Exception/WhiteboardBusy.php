<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Exception;

use RuntimeException;

/**
 * Other participants kept changing the board while an operation was saved, past the retries: the participant sends it
 * again.
 */
final class WhiteboardBusy extends RuntimeException implements CollabWhiteboardException
{
    public static function after(string $boardId, int $attempts): self
    {
        return new self(\sprintf('The board "%s" changed under each of %d attempts to save an operation.', $boardId, $attempts));
    }
}
