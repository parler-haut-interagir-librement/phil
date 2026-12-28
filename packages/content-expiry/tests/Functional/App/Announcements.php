<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ContentVerified;
use Phil\ContentExpiry\Event\ExpiryBlocked;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Event\ExpiryPlanned;
use Phil\ContentExpiry\Event\PublicationMissed;
use Phil\ContentExpiry\Event\ReviewReminder;
use RuntimeException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * What the application is told of, and refuses to hear when asked to fail.
 */
#[AsEventListener(ContentExpired::class)]
#[AsEventListener(ContentVerified::class)]
#[AsEventListener(ExpiryBlocked::class)]
#[AsEventListener(ExpiryClosed::class)]
#[AsEventListener(ExpiryPlanned::class)]
#[AsEventListener(PublicationMissed::class)]
#[AsEventListener(ReviewReminder::class)]
final class Announcements
{
    /** @var list<object> */
    public array $heard = [];

    public bool $fails = false;

    public function __invoke(object $event): void
    {
        if ($this->fails) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->heard[] = $event;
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
        return array_values(array_filter($this->heard, static fn (object $event): bool => $event instanceof $class));
    }
}
