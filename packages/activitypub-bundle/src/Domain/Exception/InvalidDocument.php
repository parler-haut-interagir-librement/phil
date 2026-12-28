<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * An actor or an activity that another server would refuse, or that one sent us malformed.
 */
final class InvalidDocument extends InvalidArgumentException implements ActivitypubException
{
    public static function missing(string $property): self
    {
        return new self(\sprintf('The document has no valid "%s".', $property));
    }

    public static function notAnAddress(string $property, string $value): self
    {
        return new self(\sprintf('The "%s" of the document, "%s", is not an https address.', $property, \strlen($value) > 200 ? substr($value, 0, 200).'…' : $value));
    }

    public static function notADate(string $property): self
    {
        return new self(\sprintf('The "%s" of the document is not an RFC 3339 date.', $property));
    }

    public static function unsupportedType(string $type): self
    {
        return new self(\sprintf('The type "%s" is not one the bundle handles.', $type));
    }

    public static function notJson(): self
    {
        return new self('The document is not a JSON object.');
    }

    public static function idMismatch(string $expected, string $actual): self
    {
        return new self(\sprintf('The document read at "%s" names itself "%s".', $expected, $actual));
    }

    public static function foreignInbox(string $actor, string $inbox): self
    {
        return new self(\sprintf('The inbox of "%s" is on another server, at "%s".', $actor, $inbox));
    }

    public static function invalidKey(string $keyId): self
    {
        return new self(\sprintf('The public key "%s" is not a PEM public key.', $keyId));
    }
}
