<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Support;

use Override;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;
use PHPUnit\Framework\Assert;
use Psr\EventDispatcher\EventDispatcherInterface;

final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }

    /**
     * The token of the last signing link sent.
     */
    public function lastToken(): string
    {
        $requested = $this->of(SignatureRequested::class);
        $last = array_pop($requested);
        Assert::assertNotNull($last);

        return $last->token;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function of(string $class): array
    {
        return array_values(array_filter($this->events, static fn (object $event): bool => $event instanceof $class));
    }
}
