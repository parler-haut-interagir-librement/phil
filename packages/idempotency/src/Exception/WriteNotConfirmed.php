<?php

declare(strict_types=1);

namespace Phil\Idempotency\Exception;

use RuntimeException;

/**
 * The store did not confirm that it wrote the key: a PSR-6 pool whose `save()` returned false — a full, read-only or
 * unreachable backend.
 *
 * Thrown by `reserve()`, it means no reservation: the operation must not run, since nothing would stop a duplicate.
 * Thrown by `complete()` or `fail()`, the key keeps its reservation, which still holds off duplicates until it expires.
 */
final class WriteNotConfirmed extends RuntimeException implements IdempotencyException
{
    public static function byStore(): self
    {
        return new self('The store did not confirm the write of this idempotency key.');
    }
}
