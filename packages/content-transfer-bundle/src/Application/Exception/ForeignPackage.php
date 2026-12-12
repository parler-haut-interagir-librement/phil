<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Exception;

use RuntimeException;

/**
 * A package names another site than the one it was expected from: kept, it would write into the identity map of that
 * other site, and update the records that came from it.
 */
final class ForeignPackage extends RuntimeException implements ContentTransferBundleExceptionInterface
{
    public static function from(string $origin, string $expected): self
    {
        return new self(\sprintf('The package comes from "%s", not from "%s".', $origin, $expected));
    }
}
