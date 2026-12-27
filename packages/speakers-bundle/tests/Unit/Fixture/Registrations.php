<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Fixture;

use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * The people registered to every talk, or to none whose reference is `empty`.
 */
final class Registrations implements AttendeeDirectory
{
    /** @var list<Attendee> */
    public array $people = [];

    /** Whether it gives its first page whatever the cursor, as a directory badly written. */
    public bool $ignoresTheCursor = false;

    /** @var list<array{int, ?string}> the limit and the cursor of each page asked */
    public array $pages = [];

    #[Override]
    public function count(Talk $talk): int
    {
        return \count($this->of($talk));
    }

    #[Override]
    public function attendees(Talk $talk, int $limit, ?string $after = null): array
    {
        $this->pages[] = [$limit, $after];
        $people = $this->of($talk);
        $read = null === $after || $this->ignoresTheCursor ? 0 : 1 + (int) array_find_key($people, static fn (Attendee $one): bool => $one->id === $after);

        return \array_slice($people, $read, $limit);
    }

    #[Override]
    public function find(Talk $talk, string $attendee): ?Attendee
    {
        return array_find($this->of($talk), static fn (Attendee $one): bool => $one->id === $attendee);
    }

    /**
     * @return list<Attendee>
     */
    private function of(Talk $talk): array
    {
        return 'empty' === $talk->reference ? [] : $this->people;
    }
}
