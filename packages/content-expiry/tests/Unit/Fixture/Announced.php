<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

/**
 * What was announced; a listener fails when asked to.
 */
final class Announced implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public bool $fails = false;

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $this->fails ? throw new RuntimeException('The mail server is down.') : $event;
    }

    /**
     * What was announced since the last time.
     *
     * @return list<object>
     */
    public function flush(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
