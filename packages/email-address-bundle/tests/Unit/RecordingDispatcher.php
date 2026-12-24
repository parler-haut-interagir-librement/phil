<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Tests\Unit;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * An event dispatcher that keeps what it is given, or throws the failure of a listener once when it is given one.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public ?Throwable $failure = null;

    /**
     * @throws Throwable the failure it was given
     */
    #[Override]
    public function dispatch(object $event): object
    {
        $failure = $this->failure;
        $this->failure = null;

        if ($failure instanceof Throwable) {
            throw $failure;
        }

        $this->events[] = $event;

        return $event;
    }
}
