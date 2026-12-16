<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;

/**
 * Hands every call to the repository it wraps and counts the calls that write: a memory store keeps the very objects
 * it is given, so only the count tells that a write was asked for.
 */
final class RecordingRepository implements ProfileRepositoryInterface
{
    /** @var array<string, int> */
    private array $writes = [];

    public function __construct(private readonly ProfileRepositoryInterface $inner)
    {
    }

    /**
     * How many times the method was called since the last reset.
     */
    public function writes(string $method): int
    {
        return $this->writes[$method] ?? 0;
    }

    public function reset(): void
    {
        $this->writes = [];
    }

    #[Override]
    public function find(string $member): ?Profile
    {
        return $this->inner->find($member);
    }

    #[Override]
    public function save(Profile $profile): void
    {
        $this->count(__FUNCTION__);
        $this->inner->save($profile);
    }

    #[Override]
    public function markVerified(string $member, array $verified, DateTimeImmutable $at): ?Profile
    {
        $this->count(__FUNCTION__);

        return $this->inner->markVerified($member, $verified, $at);
    }

    #[Override]
    public function remove(string $member): void
    {
        $this->count(__FUNCTION__);
        $this->inner->remove($member);
    }

    #[Override]
    public function fields(string $member): array
    {
        return $this->inner->fields($member);
    }

    #[Override]
    public function field(string $member, string $name): ?ProfileField
    {
        return $this->inner->field($member, $name);
    }

    #[Override]
    public function saveField(ProfileField $field): void
    {
        $this->count(__FUNCTION__);
        $this->inner->saveField($field);
    }

    #[Override]
    public function removeField(ProfileField $field): void
    {
        $this->count(__FUNCTION__);
        $this->inner->removeField($field);
    }

    #[Override]
    public function directory(array $audiences, array $filters, int $limit, int $offset): array
    {
        return $this->inner->directory($audiences, $filters, $limit, $offset);
    }

    #[Override]
    public function addNameChange(DisplayNameChange $change, int $keep): void
    {
        $this->count(__FUNCTION__);
        $this->inner->addNameChange($change, $keep);
    }

    #[Override]
    public function nameChanges(string $member, int $limit): array
    {
        return $this->inner->nameChanges($member, $limit);
    }

    private function count(string $method): void
    {
        $this->writes[$method] = $this->writes($method) + 1;
    }
}
