<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Contract;

use Closure;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;

/**
 * Where the profiles are kept, and the lock that makes the requests on one mentor run one at a time.
 */
interface ProfileRepositoryInterface
{
    public function get(string $id): ?Profile;

    public function save(Profile $profile): void;

    public function remove(Profile $profile): void;

    /**
     * A participant's profile of one role in a program, if any.
     */
    public function find(Program $program, string $participant, Role $role): ?Profile;

    /**
     * A program's open mentor profiles, at most `$limit`.
     *
     * @return list<Profile> in the order they were declared
     */
    public function openMentors(Program $program, int $limit): array;

    /**
     * A participant's profiles in every program.
     *
     * @return list<Profile>
     */
    public function ofParticipant(string $participant): array;

    /**
     * Runs the work in a transaction that holds the profile's row, the profile read again from it: two requests on one
     * mentor run one after the other, so that both cannot take the mentor's last place.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function exclusively(Profile $profile, Closure $work): mixed;
}
