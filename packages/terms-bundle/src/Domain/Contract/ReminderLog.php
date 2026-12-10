<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Domain\Contract;

/**
 * The reminders sent, by policy, version, member and day (`YYYY-MM-DD`, in the site's time zone), so that a run
 * delivered twice — two workers, a message Messenger delivers again — reminds a member of a version once a day.
 */
interface ReminderLog
{
    /**
     * Notes the reminder of the members on that day, and gives back, in their order, those it was not noted for yet:
     * the members to remind.
     *
     * @param non-empty-list<string> $members
     *
     * @return list<string>
     */
    public function claim(string $policy, int $version, array $members, string $day): array;

    /**
     * Forgets the reminder of the members on that day, one that could not be sent, so that a retry sends it.
     *
     * @param non-empty-list<string> $members
     */
    public function release(string $policy, int $version, array $members, string $day): void;

    /**
     * Forgets the reminders of the days before that one, which no run of that day can repeat.
     */
    public function forgetBefore(string $day): int;

    /**
     * Forgets the reminders of a member, for the erasure of their data.
     */
    public function erase(string $member): int;
}
