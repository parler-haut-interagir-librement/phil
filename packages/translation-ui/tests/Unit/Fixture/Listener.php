<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

/**
 * Keeps what it is told, or fails.
 */
final class Listener implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $told = [];

    public bool $fails = false;

    #[Override]
    public function dispatch(object $event): object
    {
        $this->told[] = $event;

        return $this->fails ? throw new RuntimeException('The search index is down.') : $event;
    }
}
