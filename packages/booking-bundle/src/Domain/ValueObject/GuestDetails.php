<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use SensitiveParameter;

/**
 * Who books, as they gave it: what the organiser needs to receive them, and nothing more.
 */
final readonly class GuestDetails
{
    public const int NAME_LENGTH = 120;

    public const int EMAIL_LENGTH = 254;

    public const int NOTE_LENGTH = 1_000;

    public string $name;

    public string $email;

    public ?string $note;

    /**
     * @throws InvalidDefinition when a value is empty, too long, not UTF-8 or, for the address, not one
     */
    public function __construct(
        #[SensitiveParameter]
        string $name,
        #[SensitiveParameter]
        string $email,
        #[SensitiveParameter]
        ?string $note = null,
        public string $locale = 'en',
    ) {
        $this->name = trim($name);
        $this->email = trim($email);
        // A browser counts a line break as one character, and sends two.
        $note = trim(str_replace("\r\n", "\n", $note ?? ''));
        $this->note = '' === $note ? null : $note;

        if (1 !== preg_match('/\A[^\x00-\x1F\x7F]{1,'.self::NAME_LENGTH.'}\z/u', $this->name)) {
            throw InvalidDefinition::because(\sprintf('A name has from 1 to %d characters, on one line.', self::NAME_LENGTH));
        }

        if (\strlen($this->email) > self::EMAIL_LENGTH || false === filter_var($this->email, \FILTER_VALIDATE_EMAIL, \FILTER_FLAG_EMAIL_UNICODE)) {
            throw InvalidDefinition::because('An email address is needed to reach the person who books.');
        }

        if (!mb_check_encoding($note, 'UTF-8') || mb_strlen($note) > self::NOTE_LENGTH) {
            throw InvalidDefinition::because(\sprintf('A note has at most %d characters.', self::NOTE_LENGTH));
        }

        if (1 !== preg_match('/\A[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8}){0,3}\z/', $locale)) {
            throw InvalidDefinition::because('A locale is a language tag, such as "fr" or "fr_CA".');
        }
    }
}
