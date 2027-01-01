<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\Ddd\Exception\DomainError;
use Throwable;

/**
 * A capability value refused its own construction: a blank title, a URL that is not absolute, a malformed
 * slug, a link that names neither a content nor a URL.
 *
 * Like `InvalidDimension`, the value must not exist, so the failure is an exception rather than a list of
 * violations. It is a `DomainError`, so the application catches it at its boundary without knowing the bundle,
 * and turns it into a message for whoever submitted the value.
 */
final class InvalidContent extends InvalidArgumentException implements DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    /**
     * The address, or the only content, of a kind whose contents each belong to a tenant, written outside any tenant.
     */
    public static function withoutTenant(string $resourceKey): self
    {
        return new self(\sprintf('The kind "%s" belongs to a tenant, and none is active.', $resourceKey));
    }

    /**
     * A second root of a single kind, refused before it is written or by the store.
     */
    public static function singleKindTaken(string $resourceKey, ?Throwable $previous = null): self
    {
        return new self(\sprintf('"%s" is a single kind and already has its content: edit it instead.', $resourceKey), 0, $previous);
    }
}
