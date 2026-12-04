<?php

declare(strict_types=1);

namespace Phil\InstantMessenger\Exception;

use InvalidArgumentException;

/**
 * A text that is not a handle on the messaging service it is given for.
 *
 * A handle mistyped is most often the real one — a user name, a phone number —, which is personal data: the input
 * stays out of the message, which may reach a log, and is kept in `$input`, cut to 100 characters, for a caller that
 * shows it back to the person who typed it. The service is no personal data and is named in the message.
 */
final class InvalidHandle extends InvalidArgumentException implements InstantMessengerException
{
    /** The longest part of the input kept in `$input`, in characters. */
    public const int SHOWN_LENGTH = 100;

    /**
     * @param string $message the reason, without the input
     * @param string $input   the input refused, cut to `SHOWN_LENGTH` characters by the named constructors
     */
    public function __construct(
        string $message,
        public readonly string $input,
    ) {
        parent::__construct($message);
    }

    public static function notOfType(string $input, string $type): self
    {
        return new self(\sprintf('The text is not a %s handle.', $type), mb_substr($input, 0, self::SHOWN_LENGTH));
    }

    public static function noType(string $input): self
    {
        return new self('The text is a handle on none of the accepted services.', mb_substr($input, 0, self::SHOWN_LENGTH));
    }
}
