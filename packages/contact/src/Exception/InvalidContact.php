<?php

declare(strict_types=1);

namespace Phil\Contact\Exception;

use InvalidArgumentException;

/**
 * An email address that is none, a text too long for its card, or a person name or JSContact card that cannot be made.
 *
 * An email address mistyped is most often the real address, which is personal data: the input stays out of the
 * message, which may reach a log, and is kept in `$input`, cut to 100 characters, for a caller that shows it back to
 * the person who typed it.
 */
final class InvalidContact extends InvalidArgumentException implements ContactException
{
    /** The longest part of the input kept in `$input`, in characters. */
    public const int SHOWN_LENGTH = 100;

    /**
     * @param string $message the reason, without the input
     * @param string $input   the input refused, cut to `SHOWN_LENGTH` characters; empty when the reason names none
     */
    public function __construct(
        string $message,
        public readonly string $input = '',
    ) {
        parent::__construct($message);
    }

    public static function email(string $input): self
    {
        return new self('The text is not an email address.', mb_substr($input, 0, self::SHOWN_LENGTH));
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function tooLong(string $field): self
    {
        return new self(\sprintf('The %s of a contact card is 255 characters or fewer.', $field));
    }
}
