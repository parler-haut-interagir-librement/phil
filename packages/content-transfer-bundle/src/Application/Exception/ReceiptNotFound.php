<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Exception;

use RuntimeException;

/**
 * No package was received under this identifier, or its package was let go after its import: pull it again.
 */
final class ReceiptNotFound extends RuntimeException implements ContentTransferBundleExceptionInterface
{
    public static function id(string $id): self
    {
        return new self(\sprintf('No package was received under "%s".', $id));
    }

    public static function packageReleased(string $id): self
    {
        return new self(\sprintf('The package received under "%s" was let go after its import: receive it again.', $id));
    }
}
