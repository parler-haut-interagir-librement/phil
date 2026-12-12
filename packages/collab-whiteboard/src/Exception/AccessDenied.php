<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Exception;

use Phil\CollabWhiteboard\Collaboration\Participant;
use Phil\CollabWhiteboard\Collaboration\Role;
use RuntimeException;

/**
 * A participant asked for what their role does not allow, such as a viewer drawing.
 */
final class AccessDenied extends RuntimeException implements CollabWhiteboardException
{
    public static function for(Participant $participant, Role $needed): self
    {
        return new self(\sprintf('The participant "%s" is %s; this needs %s.', $participant->id, $participant->role->value, $needed->value));
    }
}
