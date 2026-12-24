<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Http\Exception;

use InvalidArgumentException;
use Phil\UserBlocksBundle\Application\Exception\UserBlocksBundleExceptionInterface;

/**
 * A filter form the page shows again: its message is a key of the domain `phil_user_blocks`.
 *
 * @internal
 */
final class FilterRefused extends InvalidArgumentException implements UserBlocksBundleExceptionInterface
{
    /**
     * @param array<string, int|string> $parameters
     */
    public function __construct(
        string $key,
        public readonly array $parameters = [],
    ) {
        parent::__construct($key);
    }
}
