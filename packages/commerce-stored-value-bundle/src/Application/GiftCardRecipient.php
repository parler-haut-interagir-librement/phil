<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use Phil\DddBundle\Domain\Exception\InvalidValue;
use SensitiveParameter;

/**
 * Who receives the code of a gift card by email: the buyer, who hands it on, or the person it is for, with the
 * buyer's name and message.
 */
final readonly class GiftCardRecipient
{
    private const int NAME_LENGTH = 255;

    private const int MESSAGE_LENGTH = 1_000;

    private function __construct(
        #[SensitiveParameter]
        public string $email,
        #[SensitiveParameter]
        public ?string $name,
        public bool $isBuyer,
        #[SensitiveParameter]
        public ?string $from,
        #[SensitiveParameter]
        public ?string $message,
    ) {
        if (\strlen($email) > 254 || 1 !== preg_match('/^[^@\s\p{Cc}]+@[^@\s\p{Cc}]+$/uD', $email)) {
            throw InvalidValue::because('The code of a gift card is sent to an email address.');
        }

        foreach ([$name, $from] as $text) {
            if (null !== $text && ('' === trim($text) || mb_strlen($text) > self::NAME_LENGTH || 1 === preg_match('/\p{Cc}/u', $text))) {
                throw InvalidValue::because('A name on a gift card is 1 to 255 characters, on one line.');
            }
        }

        if (null !== $message && ('' === trim($message) || mb_strlen($message) > self::MESSAGE_LENGTH || 1 === preg_match('/[^\P{Cc}\t\r\n]/u', $message))) {
            throw InvalidValue::because('A message with a gift card is 1 to 1000 characters.');
        }
    }

    public static function buyer(#[SensitiveParameter] string $email, #[SensitiveParameter] ?string $name = null): self
    {
        return new self($email, $name, true, null, null);
    }

    /**
     * The person the card is for, told who sends it and what they wrote, when given.
     */
    public static function giftee(#[SensitiveParameter] string $email, #[SensitiveParameter] ?string $name = null, #[SensitiveParameter] ?string $from = null, #[SensitiveParameter] ?string $message = null): self
    {
        return new self($email, $name, false, $from, $message);
    }
}
