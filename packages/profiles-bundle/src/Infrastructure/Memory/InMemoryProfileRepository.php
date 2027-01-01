<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;

/**
 * The profiles in memory, for tests and for an application without a database. It holds them for its own life only:
 * never the store of a worker in production.
 */
final class InMemoryProfileRepository implements ProfileRepositoryInterface
{
    /** @var array<string, Profile> */
    private array $profiles = [];

    /** @var array<string, array<string, ProfileField>> */
    private array $fields = [];

    /** @var array<string, list<DisplayNameChange>> the latest first */
    private array $changes = [];

    #[Override]
    public function find(string $member): ?Profile
    {
        return $this->profiles[$member] ?? null;
    }

    #[Override]
    public function save(Profile $profile): void
    {
        $this->profiles[$profile->member()] = $profile;
    }

    #[Override]
    public function markVerified(string $member, array $verified, DateTimeImmutable $at): ?Profile
    {
        $profile = $this->profiles[$member] ?? null;
        $profile?->markVerified($verified, $at);

        return $profile;
    }

    #[Override]
    public function remove(string $member): void
    {
        unset($this->profiles[$member], $this->fields[$member], $this->changes[$member]);
    }

    #[Override]
    public function fields(string $member): array
    {
        $fields = $this->fields[$member] ?? [];
        ksort($fields, \SORT_STRING);

        return array_values($fields);
    }

    #[Override]
    public function field(string $member, string $name): ?ProfileField
    {
        return $this->fields[$member][$name] ?? null;
    }

    #[Override]
    public function saveField(ProfileField $field): void
    {
        $this->fields[$field->member()][$field->name()] = $field;
    }

    #[Override]
    public function removeField(ProfileField $field): void
    {
        unset($this->fields[$field->member()][$field->name()]);
    }

    #[Override]
    public function directory(array $audiences, array $filters, int $limit, int $offset): array
    {
        $found = array_filter(
            $this->profiles,
            fn (Profile $profile): bool => $profile->isListed() && \in_array($profile->audience(), $audiences, true) && $this->matches($profile->member(), $audiences, $filters),
        );
        usort($found, static fn (Profile $a, Profile $b): int => [self::key($a), $a->member()] <=> [self::key($b), $b->member()]);

        return \array_slice($found, $offset, $limit);
    }

    #[Override]
    public function addNameChange(DisplayNameChange $change, int $keep): void
    {
        $this->changes[$change->member()] = \array_slice([$change, ...$this->changes[$change->member()] ?? []], 0, $keep);
    }

    #[Override]
    public function nameChanges(string $member, int $limit): array
    {
        return \array_slice($this->changes[$member] ?? [], 0, $limit);
    }

    /**
     * @param list<Audience>        $audiences
     * @param array<string, string> $filters
     */
    private function matches(string $member, array $audiences, array $filters): bool
    {
        foreach ($filters as $name => $key) {
            $field = $this->fields[$member][$name] ?? null;

            if (null === $field || $key !== $field->filterKey() || !\in_array($field->audience(), $audiences, true)) {
                return false;
            }
        }

        return true;
    }

    private static function key(Profile $profile): string
    {
        return Identifier::key($profile->displayName(), Identifier::MAX_SORT_KEY_LENGTH);
    }
}
