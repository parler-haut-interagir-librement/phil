<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exception;

use RuntimeException;

/**
 * A sealed value that does not open with the bundle's key for its place: changed in the store, moved from another row,
 * or sealed under another secret.
 */
final class TamperedData extends RuntimeException implements SecretSantaRefusal
{
    public static function create(): self
    {
        return new self('A sealed value of the exchange does not open: it was changed, moved or sealed with another secret.');
    }
}
