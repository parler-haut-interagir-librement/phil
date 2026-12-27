<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Application;

use Countable;
use Override;
use Throwable;

/**
 * What failed during one run of {@see Preorders::release()} or {@see Preorders::cancel()}: given to each of its calls,
 * it lets the run go on past a pre-order that fails, which is not tried again before the next run.
 */
final class PreorderFailures implements Countable
{
    /** @var array<array-key, Throwable> by order number, which PHP turns into an integer when it is one */
    private array $failures = [];

    public function add(string $orderNumber, Throwable $failure): void
    {
        $this->failures[$orderNumber] = $failure;
    }

    public function contains(string $orderNumber): bool
    {
        return isset($this->failures[$orderNumber]);
    }

    public function first(): ?Throwable
    {
        return array_first($this->failures);
    }

    /**
     * @return array<array-key, Throwable> by order number, the first to fail first
     */
    public function all(): array
    {
        return $this->failures;
    }

    #[Override]
    public function count(): int
    {
        return \count($this->failures);
    }
}
