<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Http;

/**
 * Why a field of a form was refused: a message of the `phil_groups` domain and its ICU parameters.
 */
final readonly class FormError
{
    /**
     * @param array<string, int|string> $parameters
     */
    public function __construct(
        public string $message,
        public array $parameters = [],
    ) {
    }
}
