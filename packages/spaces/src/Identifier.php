<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidSpace;

/**
 * The identifiers the library takes from the application, checked once at its door.
 *
 * A name — of a module, a kind of space, a setting, a role or an action — is 1 to 64 lowercase letters, digits or `_`,
 * starting with a letter. A permission is a module name and an action joined by a dot: `forum.post`. A space
 * identifier is the stable identifier the application gives a group or an organization, 1 to 191 bytes of printable
 * UTF-8. A route is a route name of 1 to 191 letters, digits, `_`, `.`, `:` or `-`. A label is a translation key or a
 * text of 1 to 200 characters of printable UTF-8.
 */
final class Identifier
{
    public const int MAX_NAME_LENGTH = 64;

    public const int MAX_SPACE_ID_LENGTH = 191;

    public const int MAX_ROUTE_LENGTH = 191;

    public const int MAX_LABEL_LENGTH = 200;

    private const string NAME = '/^[a-z][a-z0-9_]{0,63}$/D';

    private const string PERMISSION = '/^([a-z][a-z0-9_]{0,63})\.[a-z][a-z0-9_]{0,63}$/D';

    private function __construct()
    {
    }

    /**
     * A name given at run time: a module, a kind, a role or a setting asked for.
     */
    public static function name(string $name, string $what = 'name'): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidSpace::because(self::nameRule($what, $name));
        }

        return $name;
    }

    /**
     * The same rule as name(), for a name inside a module definition.
     */
    public static function definitionName(string $name, string $what = 'name'): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidModule::because(self::nameRule($what, $name));
        }

        return $name;
    }

    /**
     * A permission given at run time; returns the name of the module it belongs to.
     */
    public static function permission(string $permission): string
    {
        if (1 !== preg_match(self::PERMISSION, $permission, $match)) {
            throw InvalidSpace::because(self::permissionRule($permission));
        }

        return $match[1];
    }

    /**
     * A permission declared by a module; returns the name of the module it belongs to.
     */
    public static function definitionPermission(string $permission): string
    {
        if (1 !== preg_match(self::PERMISSION, $permission, $match)) {
            throw InvalidModule::because(self::permissionRule($permission));
        }

        return $match[1];
    }

    public static function spaceId(string $id): string
    {
        if ('' === trim($id) || \strlen($id) > self::MAX_SPACE_ID_LENGTH || !mb_check_encoding($id, 'UTF-8') || 1 === preg_match('/\p{C}/u', $id)) {
            throw InvalidSpace::because(\sprintf('A space identifier is 1 to %d bytes of printable UTF-8, not only spaces.', self::MAX_SPACE_ID_LENGTH));
        }

        return $id;
    }

    public static function route(string $route): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9_.:-]{1,191}$/D', $route)) {
            throw InvalidModule::because(\sprintf('A route is a route name of 1 to %d letters, digits, "_", ".", ":" or "-".', self::MAX_ROUTE_LENGTH));
        }

        return $route;
    }

    public static function label(string $label): string
    {
        if ('' === trim($label) || !mb_check_encoding($label, 'UTF-8') || mb_strlen($label, 'UTF-8') > self::MAX_LABEL_LENGTH || 1 === preg_match('/\p{C}/u', $label)) {
            throw InvalidModule::because(\sprintf('A label is 1 to %d characters of printable UTF-8, not only spaces.', self::MAX_LABEL_LENGTH));
        }

        return $label;
    }

    /**
     * A short, printable excerpt of a value refused, for an error message.
     */
    public static function excerpt(string $value): string
    {
        return mb_strimwidth((string) preg_replace('/\p{C}/u', '?', mb_scrub($value, 'UTF-8')), 0, 80, '…', 'UTF-8');
    }

    private static function nameRule(string $what, string $name): string
    {
        return \sprintf('The %s "%s" is refused: a name is 1 to %d lowercase letters, digits or "_", starting with a letter.', $what, self::excerpt($name), self::MAX_NAME_LENGTH);
    }

    private static function permissionRule(string $permission): string
    {
        return \sprintf('The permission "%s" is refused: a permission is a module name and an action joined by a dot, such as "forum.post".', self::excerpt($permission));
    }
}
