<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Model;

use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;

/**
 * The checks every participant identifier passes: an identifier the application gives — an account, a member —, never
 * a name or an address. One that looks like an e-mail address is refused, since an address changes and identifies a
 * person.
 */
final class Participant
{
    /** The longest participant identifier, in bytes. */
    public const int LENGTH = 255;

    /** What an e-mail address looks like: something, an at sign, a domain with a dot. */
    private const string EMAIL = '/^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/D';

    private function __construct()
    {
    }

    /**
     * @throws InvalidMentoring when the participant is empty, too long or an e-mail address
     */
    public static function checked(string $participant): string
    {
        if ('' === $participant || \strlen($participant) > self::LENGTH) {
            throw InvalidMentoring::because(\sprintf('A participant is an identifier of 1 to %d bytes.', self::LENGTH));
        }

        if (1 === preg_match(self::EMAIL, $participant)) {
            throw InvalidMentoring::because('A participant is a stable identifier, never an e-mail address.');
        }

        return $participant;
    }
}
