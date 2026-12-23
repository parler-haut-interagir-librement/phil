<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;

/**
 * Where the profiles, their fields and their history of names are kept. Each write is done when the method returns.
 */
interface ProfileRepositoryInterface
{
    public function find(string $member): ?Profile;

    public function save(Profile $profile): void;

    /**
     * Marks verified the links of the profile as it is stored now, read and written in one atomic step: a verification
     * that took its time never writes back links changed or removed meanwhile.
     *
     * @param list<string> $verified the canonical addresses found to link back
     *
     * @return Profile|null the profile as written, or null when it is gone
     */
    public function markVerified(string $member, array $verified, DateTimeImmutable $at): ?Profile;

    /**
     * Removes the member's profile, its fields and its history of names, each of them even when the others are gone.
     */
    public function remove(string $member): void;

    /**
     * The member's fields, by name.
     *
     * @return list<ProfileField>
     */
    public function fields(string $member): array;

    public function field(string $member, string $name): ?ProfileField;

    public function saveField(ProfileField $field): void;

    public function removeField(ProfileField $field): void;

    /**
     * The listed profiles whose page audience is one of those given and that hold, for each filter, a field of that
     * name, of that key and of one of those audiences; by sort key then member.
     *
     * @param list<Audience>        $audiences
     * @param array<string, string> $filters   the field names and the keys their values must have
     *
     * @return list<Profile>
     */
    public function directory(array $audiences, array $filters, int $limit, int $offset): array;

    /**
     * Keeps a name the member left, then forgets the oldest beyond the number given.
     */
    public function addNameChange(DisplayNameChange $change, int $keep): void;

    /**
     * The names the member left, the latest first.
     *
     * @return list<DisplayNameChange>
     */
    public function nameChanges(string $member, int $limit): array;
}
