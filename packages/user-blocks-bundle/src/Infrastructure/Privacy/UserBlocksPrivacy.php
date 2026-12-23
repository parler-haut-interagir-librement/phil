<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\Identifier;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;

/**
 * The user blocks' part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier.
 *
 * The export gives the measures the member holds — the kind of target, the target, the level, since when and until
 * when — and their keyword filters, as `FilterDefinition::toArray()` writes them. It never gives the measures other
 * members hold on them: those are private to whoever holds them, and the library never tells the target. It gives too
 * the measures of the instance the member lifted for themselves. The erasure deletes the measures the member holds,
 * those held on them as a member, their filters and their lifts. Running it again finds
 * nothing more and reports the same.
 */
final readonly class UserBlocksPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'user_blocks';

    public function __construct(
        private UserBlocksStoreInterface $store,
        private string $prefix = UserBlocksTables::DEFAULT_PREFIX,
        private ?InstanceBlocksStoreInterface $instance = null,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $member = $this->member($subject);

        if (null === $member) {
            return [];
        }

        return array_filter([
            'restrictions' => array_map(static fn (Restriction $restriction): array => [
                'kind' => $restriction->target->kind->value,
                'target' => $restriction->target->value,
                'level' => $restriction->level->value,
                'since' => $restriction->since->format(DateTimeInterface::ATOM),
                'until' => $restriction->until?->format(DateTimeInterface::ATOM),
            ], $this->store->restrictionsOf($member)),
            'keyword_filters' => array_map(static fn (KeywordFilter $filter): array => [
                'id' => $filter->id,
                'since' => $filter->since->format(DateTimeInterface::ATOM),
                'until' => $filter->until?->format(DateTimeInterface::ATOM),
            ] + $filter->definition->toArray(), $this->store->filtersOf($member)),
            'instance_lifts' => array_map(static fn (string $key): array => array_combine(['kind', 'target'], explode(':', $key, 2)), $this->instance?->liftedBy([$member])[$member] ?? []),
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if (null !== $member) {
            $this->store->forget($member);
            $this->instance?->forget($member);
        }

        return ErasureReport::of(self::MODULE, [
            UserBlocksTables::restrictions($this->prefix) => ErasureEffect::Deleted,
            UserBlocksTables::filters($this->prefix) => ErasureEffect::Deleted,
        ] + ($this->instance instanceof InstanceBlocksStoreInterface ? [UserBlocksTables::instanceLifts($this->prefix) => ErasureEffect::Deleted] : []));
    }

    /**
     * The member a subject names, or null for an identifier no member can have.
     */
    private function member(DataSubject $subject): ?string
    {
        try {
            return Identifier::member($subject->value);
        } catch (UserBlocksExceptionInterface) {
            return null;
        }
    }
}
