<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Events;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One occurrence of a site event, as the chat service shows it: a place outside the service, a start and an end.
 * A recurring event is mirrored one occurrence at a time, each under its own site id.
 */
final readonly class CommunityEvent
{
    public function __construct(
        public string $siteId,
        public string $name,
        public string $location,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public ?string $description = null,
        public bool $cancelled = false,
    ) {
        if ('' === $siteId) {
            throw new InvalidArgumentException('A mirrored event needs its id on the site.');
        }

        $this->assertLength($name, 100, 'name');
        $this->assertLength($location, 100, 'location');

        if (null !== $description) {
            $this->assertLength($description, 1000, 'description');
        }

        if ($endsAt <= $startsAt) {
            throw new InvalidArgumentException('An event ends after it starts.');
        }
    }

    private function assertLength(string $text, int $maximum, string $what): void
    {
        $length = mb_strlen($text);

        if (0 === $length || $length > $maximum) {
            throw new InvalidArgumentException(\sprintf('An event %s is 1 to %d characters long.', $what, $maximum));
        }
    }
}
