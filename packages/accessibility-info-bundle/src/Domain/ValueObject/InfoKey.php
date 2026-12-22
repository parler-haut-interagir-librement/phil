<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\ValueObject;

use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidKey;

/**
 * The key of a venue or an event in the address of its page: 1 to 64 lower-case letters, digits or "-", starting with
 * a letter or a digit, so that it reads the same in a route, a table and a sealing context.
 */
final readonly class InfoKey
{
    public const string PATTERN = '[a-z0-9][a-z0-9-]{0,63}';

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidKey when the key is not 1 to 64 lower-case letters, digits or "-"
     */
    public static function of(string $value): self
    {
        if (1 !== preg_match('/^'.self::PATTERN.'$/D', $value)) {
            throw InvalidKey::because(\sprintf('The key "%s" is not 1 to 64 lower-case letters, digits or "-", starting with a letter or a digit.', mb_substr($value, 0, 80)));
        }

        return new self($value);
    }
}
