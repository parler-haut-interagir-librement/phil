<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Fixture;

use Override;
use Phil\MentoringBundle\Domain\Contract\MentorshipRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Program;

final class InMemoryMentorships implements MentorshipRepositoryInterface
{
    /** @var array<string, Mentorship> */
    public array $mentorships = [];

    /** @var int how many times `save()` was called */
    public int $saves = 0;

    /** @var list<int> the limits `ofParticipant()` was given */
    public array $limits = [];

    #[Override]
    public function get(string $id): ?Mentorship
    {
        return $this->mentorships[$id] ?? null;
    }

    #[Override]
    public function save(Mentorship $mentorship): void
    {
        ++$this->saves;
        $this->mentorships[$mentorship->id] = $mentorship;
    }

    #[Override]
    public function live(Program $program, string $mentor, string $mentee): ?Mentorship
    {
        foreach ($this->liveIn($program) as $mentorship) {
            if ($mentorship->mentor() === $mentor && $mentorship->mentee() === $mentee) {
                return $mentorship;
            }
        }

        return null;
    }

    #[Override]
    public function liveOfMentee(Program $program, string $mentee): ?Mentorship
    {
        foreach ($this->liveIn($program) as $mentorship) {
            if ($mentorship->mentee() === $mentee) {
                return $mentorship;
            }
        }

        return null;
    }

    #[Override]
    public function liveCounts(Program $program, array $mentors): array
    {
        $counts = [];

        foreach ($this->liveIn($program) as $mentorship) {
            if (\in_array($mentorship->mentor(), $mentors, true)) {
                $counts[$mentorship->mentor()] = ($counts[$mentorship->mentor()] ?? 0) + 1;
            }
        }

        return $counts;
    }

    #[Override]
    public function ofParticipant(string $participant, int $limit): array
    {
        $this->limits[] = $limit;
        $mentorships = array_filter($this->mentorships, static fn (Mentorship $mentorship): bool => $mentorship->involves($participant));

        return \array_slice(array_reverse(array_values($mentorships)), 0, $limit);
    }

    #[Override]
    public function involving(string $participant, int $limit, ?string $after = null, bool $live = false): array
    {
        $mentorships = array_filter($this->mentorships, static fn (Mentorship $mentorship): bool => $mentorship->involves($participant) && $mentorship->id > ($after ?? '') && (!$live || $mentorship->status()->isLive()));
        ksort($mentorships, \SORT_STRING);

        return \array_slice(array_values($mentorships), 0, $limit);
    }

    /**
     * @return list<Mentorship>
     */
    private function liveIn(Program $program): array
    {
        return array_values(array_filter($this->mentorships, static fn (Mentorship $mentorship): bool => $mentorship->program() === $program && $mentorship->status()->isLive()));
    }
}
