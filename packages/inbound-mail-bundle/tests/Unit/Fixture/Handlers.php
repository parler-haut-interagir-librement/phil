<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

use Override;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The handlers of the routes by their service names.
 */
final readonly class Handlers implements ContainerInterface
{
    /**
     * @param array<string, object> $handlers
     */
    public function __construct(
        private array $handlers,
    ) {
    }

    #[Override]
    public function get(string $id): object
    {
        return $this->handlers[$id] ?? throw new RuntimeException('No handler '.$id);
    }

    #[Override]
    public function has(string $id): bool
    {
        return isset($this->handlers[$id]);
    }
}
