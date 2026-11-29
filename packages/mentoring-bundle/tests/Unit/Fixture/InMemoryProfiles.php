<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\MentoringBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;

/**
 * The profiles in memory; `exclusively()` records the profiles it locks, in order, and whether each lock is held.
 */
final class InMemoryProfiles implements ProfileRepositoryInterface
{
    /** @var array<string, Profile> */
    public array $profiles = [];

    /** @var list<string> the participants locked, in the order the locks were taken */
    public array $locked = [];

    /** @var array<string, true> the participants whose lock is held now */
    public array $held = [];

    /** @var list<int> the limits `openMentors()` was given */
    public array $limits = [];

    #[Override]
    public function get(string $id): ?Profile
    {
        return $this->profiles[$id] ?? null;
    }

    /** @var list<string> the identifiers of the profiles saved, in order */
    public array $saved = [];

    #[Override]
    public function save(Profile $profile): void
    {
        $this->saved[] = $profile->id;
        $this->profiles[$profile->id] = $profile;
    }

    #[Override]
    public function remove(Profile $profile): void
    {
        unset($this->profiles[$profile->id]);
    }

    #[Override]
    public function find(Program $program, string $participant, Role $role): ?Profile
    {
        foreach ($this->profiles as $profile) {
            if ($profile->program() === $program && $profile->participant() === $participant && $profile->role() === $role) {
                return $profile;
            }
        }

        return null;
    }

    #[Override]
    public function openMentors(Program $program, int $limit): array
    {
        $this->limits[] = $limit;
        $mentors = array_filter($this->profiles, static fn (Profile $profile): bool => $profile->program() === $program && Role::Mentor === $profile->role() && $profile->isOpen());

        return \array_slice(array_values($mentors), 0, $limit);
    }

    #[Override]
    public function ofParticipant(string $participant): array
    {
        return array_values(array_filter($this->profiles, static fn (Profile $profile): bool => $profile->participant() === $participant));
    }

    #[Override]
    public function exclusively(Profile $profile, Closure $work): mixed
    {
        $this->locked[] = $profile->participant();
        $this->held[$profile->participant()] = true;

        try {
            return $work();
        } finally {
            unset($this->held[$profile->participant()]);
        }
    }
}
