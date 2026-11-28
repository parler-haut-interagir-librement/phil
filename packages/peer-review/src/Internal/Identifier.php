<?php

declare(strict_types=1);

namespace Phil\PeerReview\Internal;

use Phil\PeerReview\Exception\InvalidInput;

/**
 * The check of every identifier the library keeps: 1 to 255 bytes, no control character, never an email address. A
 * participant is named by a stable opaque identifier, so that a store or an event never carries personal data.
 *
 * @internal
 */
final class Identifier
{
    public const int MAX_LENGTH = 255;

    private const string EMAIL = '/^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/D';

    /**
     * @throws InvalidInput
     */
    public static function check(string $id, string $what): string
    {
        if ('' === $id || \strlen($id) > self::MAX_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw InvalidInput::because(\sprintf('%s identifiers are 1 to %d bytes without control characters.', ucfirst($what), self::MAX_LENGTH));
        }

        if (1 === preg_match(self::EMAIL, $id)) {
            throw InvalidInput::because(\sprintf('%s identifiers are stable opaque identifiers, never email addresses.', ucfirst($what)));
        }

        return $id;
    }
}
