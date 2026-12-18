<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Domain\Exception;

use DomainException;

/**
 * A cache context gave a value it did not declare: cached under a fingerprint of its own, it would make a variant no
 * one bounded, and cached under the default one, it would show the default visitors another context's page.
 */
final class UndeclaredContextValue extends DomainException
{
    /**
     * @param list<string> $declared
     */
    public static function of(string $context, string $value, array $declared): self
    {
        return new self(\sprintf('The cache context "%s" gave "%s", which is not one of its values: "%s".', $context, $value, implode('", "', $declared)));
    }
}
