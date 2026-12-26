<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Exception;

use InvalidArgumentException;
use Override;
use Throwable;

/**
 * An entry, an outline or a destination that cannot be.
 */
final class InvalidOutline extends InvalidArgumentException implements MenuBuilderException
{
    /**
     * @param array<string, string> $parameters
     */
    public function __construct(
        string $message,
        private readonly string $key,
        private readonly array $parameters,
        ?Throwable $previous,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * @param array<string, string> $parameters
     */
    public static function because(string $message, string $key = 'error.invalid', array $parameters = [], ?Throwable $previous = null): self
    {
        return new self($message, $key, $parameters, $previous);
    }

    #[Override]
    public function translationKey(): string
    {
        return $this->key;
    }

    #[Override]
    public function translationParameters(): array
    {
        return $this->parameters;
    }
}
