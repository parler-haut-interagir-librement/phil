<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Contract;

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
     * Removes the member's profile, its fields and its history of names; nothing when there is none.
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
