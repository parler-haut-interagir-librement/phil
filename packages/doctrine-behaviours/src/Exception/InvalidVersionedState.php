<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Exception;

use LogicException;

/**
 * A version keeps mapped fields, the only changes that can fork it; a sealed field takes a cipher to seal and open.
 */
final class InvalidVersionedState extends LogicException
{
    public static function unmapped(string $class, string $field): self
    {
        return new self(\sprintf('%s::versionedState() names "%s", which the entity does not map: a version keeps mapped fields and associations, by their names.', $class, $field));
    }

    public static function noCipher(): self
    {
        return new self('PersonalFieldPolicy::Encrypt seals the personal fields of the versions with a VersionCipher, and none was given.');
    }

    public static function sealed(string $class, string $field): self
    {
        return new self(\sprintf('A version of %s holds "%s" sealed, and no VersionCipher was given to open it.', $class, $field));
    }

    public static function unknownAlgorithm(string $class, string $field, string $algorithm): self
    {
        return new self(\sprintf('A version of %s holds "%s" sealed with the algorithm "%s", which no VersionCipher given names.', $class, $field, $algorithm));
    }

    public static function invalidAlgorithm(string $algorithm): self
    {
        return new self(\sprintf('A VersionCipher names its algorithm with 1 to 64 lowercase letters, digits, ".", "_" or "-", "%s" is not such a name.', $algorithm));
    }

    public static function duplicateAlgorithm(string $algorithm): self
    {
        return new self(\sprintf('Two VersionCipher name the algorithm "%s": a sealed value would not say which one opens it.', $algorithm));
    }
}
