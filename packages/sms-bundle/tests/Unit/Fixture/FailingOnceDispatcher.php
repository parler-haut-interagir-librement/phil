<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Fixture;

use Override;
use Phil\SmsBundle\Domain\Event\RecipientOptedOut;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

/**
 * A listener of the application that fails the first time it is told of a withdrawal.
 */
final class FailingOnceDispatcher implements EventDispatcherInterface
{
    /** @var list<RecipientOptedOut> */
    public array $handled = [];

    private bool $failed = false;

    #[Override]
    public function dispatch(object $event): object
    {
        if ($event instanceof RecipientOptedOut) {
            if (!$this->failed) {
                $this->failed = true;

                throw new RuntimeException('The listener is down.');
            }

            $this->handled[] = $event;
        }

        return $event;
    }
}
