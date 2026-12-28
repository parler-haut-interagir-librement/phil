<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Fixture;

use Override;
use Phil\MentoringBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;

final class InMemoryMeetings implements MeetingRepositoryInterface
{
    /** @var list<Meeting> */
    public array $meetings = [];

    /** @var list<int> the limits `ofMentorship()` was given */
    public array $limits = [];

    #[Override]
    public function save(Meeting $meeting): void
    {
        $this->meetings[] = $meeting;
    }

    #[Override]
    public function last(Mentorship $mentorship): ?Meeting
    {
        return $this->sorted($mentorship)[0] ?? null;
    }

    #[Override]
    public function ofMentorship(Mentorship $mentorship, int $limit): array
    {
        $this->limits[] = $limit;

        return \array_slice($this->sorted($mentorship), 0, $limit);
    }

    #[Override]
    public function involving(string $participant, int $limit, ?string $after = null): array
    {
        $meetings = array_filter($this->meetings, static fn (Meeting $meeting): bool => $meeting->mentorship()->involves($participant) && $meeting->id > ($after ?? ''));
        usort($meetings, static fn (Meeting $one, Meeting $other): int => $one->id <=> $other->id);

        return \array_slice($meetings, 0, $limit);
    }

    /**
     * @return list<Meeting>
     */
    private function sorted(Mentorship $mentorship): array
    {
        $meetings = array_values(array_filter($this->meetings, static fn (Meeting $meeting): bool => $meeting->mentorship() === $mentorship));
        usort($meetings, static fn (Meeting $a, Meeting $b): int => $b->endsAt() <=> $a->endsAt());

        return $meetings;
    }
}
