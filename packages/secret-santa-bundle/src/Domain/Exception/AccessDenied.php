<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exception;

use RuntimeException;

/**
 * Someone asked for what is not theirs to see or do. The message never says what they would have learned.
 */
final class AccessDenied extends RuntimeException implements SecretSantaRefusal
{
    public static function notOrganizer(): self
    {
        return new self('Only the organizer of the exchange may do this.');
    }

    public static function notParticipant(): self
    {
        return new self('Only a participant of the exchange may do this.');
    }

    /**
     * The same refusal for a question that does not exist and one asked of someone else, so that nobody learns which.
     */
    public static function notYourQuestion(): self
    {
        return new self('This question was not asked of you.');
    }
}
