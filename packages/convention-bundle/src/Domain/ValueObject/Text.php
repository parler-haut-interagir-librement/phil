<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\ValueObject;

use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;

/**
 * The checks the models share on what they are given: identifiers and names.
 *
 * @internal
 */
final readonly class Text
{
    /** The longest identifier: a UUID written out. */
    public const int ID = 36;

    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     */
    public static function id(string $id, string $what): string
    {
        if ('' === $id || \strlen($id) > self::ID) {
            throw InvalidProgramme::because(\sprintf('The identifier of %s is 1 to %d bytes long.', $what, self::ID));
        }

        return $id;
    }

    /**
     * The name trimmed, 1 to `$max` characters long.
     *
     * @return non-empty-string
     */
    public static function name(string $name, int $max, string $what): string
    {
        $name = trim($name);

        if ('' === $name || mb_strlen($name) > $max) {
            throw InvalidProgramme::because(\sprintf('The %s is 1 to %d characters long.', $what, $max));
        }

        return $name;
    }
}
