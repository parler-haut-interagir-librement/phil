<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Domain\Exception;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\Ddd\Exception\DomainError;
use Phil\LocaleDimensions\Locale;
use RuntimeException;

/**
 * The draft is no longer the one the caller read: someone else changed it meanwhile, and nothing was written.
 */
final class DraftChanged extends RuntimeException implements DomainError
{
    public static function since(ContentReference $reference, Locale $locale): self
    {
        return new self(\sprintf('The draft of "%s" in the locale "%s" changed since it was read: read it again first.', $reference->toString(), $locale->value));
    }
}
