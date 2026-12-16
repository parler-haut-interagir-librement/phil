<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application\Exception;

use Phil\ContentTransfer\ItemRef;
use RuntimeException;
use Throwable;

/**
 * The identity map cannot hold an item beside another whose identifier its table compares as equal: a table left in
 * the padding collation `utf8mb4_bin` of MySQL or MariaDB, where `42 ` is `42`. Nothing was written; the table's
 * migration to a collation that does not pad lets both in.
 */
final class IdentityCollision extends RuntimeException implements ContentTransferBundleExceptionInterface
{
    public static function of(string $origin, ItemRef $ref, Throwable $previous): self
    {
        return new self(\sprintf('The identity map holds another item of "%s" under the key of "%s": its table compares identifiers that differ as equal.', $origin, $ref->key()), previous: $previous);
    }
}
