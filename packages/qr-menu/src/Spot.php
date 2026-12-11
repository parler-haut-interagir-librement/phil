<?php

declare(strict_types=1);

namespace Phil\QrMenu;

use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Internal\Rules;
use Random\Randomizer;

/**
 * A place where a code is posted, a table or a counter, under a token drawn at random. The address in the code ends
 * with the token, never with the table's number: nobody reaches the menu of another table, nor counts the tables, by
 * changing a digit. The application keeps each spot, finds it by its token when the code is read, and draws a new
 * one to retire a code.
 */
final readonly class Spot
{
    /** Crockford's base 32 in lower case: no `i`, `l`, `o` nor `u`, so that a token typed from the card is not misread. */
    public const string ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';

    /** 16 characters of 32 are 80 bits: too many to guess, short enough to type. */
    public const int TOKEN_LENGTH = 16;

    public const int MAX_LABEL_LENGTH = 100;

    public string $label;

    /**
     * @param string $label what the staff and the guests call the spot, such as `Table 4`
     *
     * @throws InvalidMenu when the token is not 16 characters of the alphabet, or the label breaks a rule
     */
    public function __construct(
        public string $token,
        string $label,
    ) {
        if (!self::isToken($token)) {
            throw InvalidMenu::because(\sprintf('the token "%s" is not %d characters of Crockford\'s base 32 in lower case', $token, self::TOKEN_LENGTH));
        }

        $this->label = Rules::text($label, 'the label of a spot', self::MAX_LABEL_LENGTH);
    }

    /**
     * A spot under a fresh token, drawn by the secure engine unless a test gives a seeded one.
     *
     * @throws InvalidMenu when the label breaks a rule
     */
    public static function create(string $label, ?Randomizer $randomizer = null): self
    {
        return new self(($randomizer ?? new Randomizer())->getBytesFromString(self::ALPHABET, self::TOKEN_LENGTH), $label);
    }

    /**
     * Whether a text read from an address can be a token, before the application looks it up.
     */
    public static function isToken(string $text): bool
    {
        return 1 === preg_match('/^['.self::ALPHABET.']{'.self::TOKEN_LENGTH.'}$/D', $text);
    }

    /**
     * The address of the menu at this spot: the base address of the menu, then the token.
     *
     * @param string $base an absolute `https` or `http` address with an ASCII host and path, without query nor fragment
     *
     * @throws InvalidMenu when the base address is not one
     */
    public function url(string $base): string
    {
        if (1 !== preg_match('#^https?://[A-Za-z0-9.-]+(?::\d{1,5})?(?:/[\x21\x22\x24-\x3E\x40-\x7E]*)?$#D', $base)) {
            throw InvalidMenu::because(\sprintf('the base address "%s" is not an absolute https or http address with an ASCII host and path, without query nor fragment', $base));
        }

        return rtrim($base, '/').'/'.$this->token;
    }
}
