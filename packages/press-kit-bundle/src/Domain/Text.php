<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * The texts of a press kit: trimmed, valid UTF-8, without control characters but the line breaks of a long text,
 * within a length counted in characters; its addresses, HTTPS or a path of the site; its keys and its media.
 *
 * @internal
 */
final readonly class Text
{
    public const int URL_LENGTH = 2048;

    private const string KEY = '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/D';

    private const string MEDIUM = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    private const string EMAIL = '/^[^\s@<>"]{1,64}@[^\s@<>"]+\.[^\s@<>".]+$/uD';

    private function __construct()
    {
    }

    /**
     * A text on one line.
     *
     * @return non-empty-string
     *
     * @throws InvalidPressKit
     */
    public static function of(string $value, int $max, string $what): string
    {
        $value = trim($value);

        if ('' === $value) {
            throw InvalidPressKit::because(\sprintf('The %s is empty.', $what));
        }

        if (1 !== preg_match('/^\P{Cc}+$/u', $value)) {
            throw InvalidPressKit::because(\sprintf('The %s is not UTF-8 text on one line.', $what));
        }

        return self::bounded($value, $max, $what);
    }

    /**
     * An optional text on one line: null, or empty once trimmed, is none.
     *
     * @throws InvalidPressKit
     */
    public static function optional(?string $value, int $max, string $what): ?string
    {
        return null === $value || '' === trim($value) ? null : self::of($value, $max, $what);
    }

    /**
     * A text of several lines, its line breaks written `\n`, without the blank lines it starts or ends with.
     *
     * @return non-empty-string
     *
     * @throws InvalidPressKit
     */
    public static function lines(string $value, int $max, string $what): string
    {
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));

        if ('' === $value) {
            throw InvalidPressKit::because(\sprintf('The %s is empty.', $what));
        }

        if (1 !== preg_match('/^[\P{Cc}\n]+$/u', $value)) {
            throw InvalidPressKit::because(\sprintf('The %s is not UTF-8 text.', $what));
        }

        return self::bounded($value, $max, $what);
    }

    /**
     * An optional text of several lines: null, or empty once trimmed, is none.
     *
     * @throws InvalidPressKit
     */
    public static function optionalLines(?string $value, int $max, string $what): ?string
    {
        return null === $value || '' === trim($value) ? null : self::lines($value, $max, $what);
    }

    /**
     * An address: HTTPS, or a path of the site, without spaces.
     *
     * @return non-empty-string
     *
     * @throws InvalidPressKit
     */
    public static function address(string $value, string $what): string
    {
        $value = trim($value);

        if (\strlen($value) > self::URL_LENGTH || 1 !== preg_match('#^(https://[^/\s?\#]|/(?![/\\\\]))[!-~]*$#', $value)) {
            throw InvalidPressKit::because(\sprintf('The address of %s is an HTTPS address or a path of the site, without spaces.', $what));
        }

        return $value;
    }

    /**
     * A key of the address: lowercase letters, digits and inner hyphens, 64 characters at most.
     *
     * @return non-empty-string
     *
     * @throws InvalidPressKit
     */
    public static function key(string $value, string $what): string
    {
        if (1 !== preg_match(self::KEY, $value)) {
            throw InvalidPressKit::because(\sprintf('The %s is lowercase letters, digits and inner hyphens, 64 characters at most; "%s" is not.', $what, $value));
        }

        return $value;
    }

    /**
     * The tag of a language, such as `fr`, `fr-CA` or `zh-Hant-TW`.
     *
     * @throws InvalidPressKit
     */
    public static function language(?string $value): ?string
    {
        if (null !== $value && 1 !== preg_match('/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-([A-Z]{2}|\d{3}))?$/D', $value)) {
            throw InvalidPressKit::because(\sprintf('The language of a press kit is a tag such as fr or fr-CA; "%s" is not.', $value));
        }

        return $value;
    }

    /**
     * The identifier of a medium of phil/media-bundle: a lowercase UUID.
     *
     * @return non-empty-string
     *
     * @throws InvalidPressKit
     */
    public static function medium(string $value, string $what): string
    {
        if (1 !== preg_match(self::MEDIUM, $value)) {
            throw InvalidPressKit::because(\sprintf('The medium of %s is a lowercase UUID; "%s" is not.', $what, $value));
        }

        return $value;
    }

    /**
     * An optional email address, on one line, with a domain that has a dot.
     *
     * @throws InvalidPressKit
     */
    public static function email(?string $value): ?string
    {
        if (null === $value || '' === trim($value)) {
            return null;
        }

        $value = self::of($value, 254, 'email address of the press contact');

        if (1 !== preg_match(self::EMAIL, $value)) {
            throw InvalidPressKit::because(\sprintf('"%s" is not an email address.', $value));
        }

        return $value;
    }

    /**
     * Whether two names are the same, compared without case and around their spaces: what the erasure of a person
     * matches.
     */
    public static function sameName(string $one, string $other): bool
    {
        return mb_strtolower(trim($one)) === mb_strtolower(trim($other));
    }

    /**
     * @return non-empty-string
     */
    private static function bounded(string $value, int $max, string $what): string
    {
        if ('' === $value || mb_strlen($value) > $max) {
            throw InvalidPressKit::because(\sprintf('The %s has %d characters at most.', $what, $max));
        }

        return $value;
    }
}
