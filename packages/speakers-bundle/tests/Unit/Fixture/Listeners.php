<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

/**
 * Keeps the events it hears, then fails on those of a class, as a listener of the application may.
 */
final class Listeners implements EventDispatcherInterface
{
    /** @var list<object> */
    private array $heard = [];

    /** @var class-string|null */
    public ?string $failsOn = null;

    /**
     * @return list<object>
     */
    public function heard(): array
    {
        return $this->heard;
    }

    public function forget(): void
    {
        $this->heard = [];
    }

    #[Override]
    public function dispatch(object $event): object
    {
        $this->heard[] = $event;

        return $event::class === $this->failsOn ? throw new RuntimeException('A listener failed.') : $event;
    }
}
