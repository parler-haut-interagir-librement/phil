<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http\Exception;

use RuntimeException;

/**
 * A form the page shows again with the reason: a key of the translations, its parameters, and the field to mend.
 */
final class ChangeRefused extends RuntimeException
{
    /**
     * @param array<string, int|string> $parameters
     */
    public function __construct(
        string $message,
        public readonly array $parameters = [],
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }
}
