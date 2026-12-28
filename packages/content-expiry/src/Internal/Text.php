<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Internal;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Exception\InvalidExpiry;

/**
 * The names and identifiers the application gives, checked once at the door.
 *
 * @internal
 */
final class Text
{
    private function __construct()
    {
    }

    /**
     * A stable identifier of a person, in the form phil/audit-bundle records; never an email address.
     */
    public static function actor(string $actor): string
    {
        return self::isActor($actor)
            ? $actor
            : throw InvalidExpiry::because('A person is a stable identifier of 1 to 128 letters, digits, ".", "_", ":" or "-", never an email address.');
    }

    /**
     * What the stores look a person up by: no other text is ever kept, and a database may refuse it, or take it for
     * another one.
     */
    public static function isActor(string $actor): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $actor);
    }

    public static function action(string $action): string
    {
        return 1 === preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $action)
            ? $action
            : throw InvalidExpiry::because('An action is 1 to 64 lower-case letters, digits or "_", starting with a letter.');
    }

    public static function target(?string $target): ?string
    {
        if (null === $target) {
            return null;
        }

        if ('' === $target || \strlen($target) > 191 || 1 !== preg_match('/^\P{C}+$/uD', $target)) {
            throw InvalidExpiry::because('A target is 1 to 191 bytes of printable UTF-8.');
        }

        return $target;
    }

    public static function days(string $what, int $days): int
    {
        return $days >= 1 && $days <= 36500
            ? $days
            : throw InvalidExpiry::because(\sprintf('%s is 1 to 36,500 days.', $what));
    }

    /**
     * The message of a failure, short enough for its column.
     */
    public static function reason(string $message): string
    {
        return mb_strcut(mb_scrub(str_replace("\0", '', $message), 'UTF-8'), 0, 500, 'UTF-8');
    }

    public static function name(Publication $publication): string
    {
        return $publication->reference->toString().'@'.$publication->locale->value;
    }
}
