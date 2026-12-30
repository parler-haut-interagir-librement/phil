<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours;

use Closure;
use Doctrine\Common\Collections\Criteria;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Query;
use Phil\DoctrineBehaviours\Contract\AttributedVersion;
use Phil\DoctrineBehaviours\Contract\PersonalFields;
use Phil\DoctrineBehaviours\Contract\Versionable;
use Phil\DoctrineBehaviours\Contract\VersionCipher;
use Phil\DoctrineBehaviours\Contract\VersionRestoreGuard;
use Phil\DoctrineBehaviours\Exception\InvalidVersionedState;
use Phil\DoctrineBehaviours\Exception\UnknownVersion;
use Phil\DoctrineBehaviours\Exception\VersionErased;
use Phil\DoctrineBehaviours\Exception\VersionRestoreDenied;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Psr\Clock\ClockInterface;
use RuntimeException;
use SortDirection;
use Throwable;

/**
 * The versions of a `Versionable` record: which were frozen, freezing the one being worked on, and going back to a
 * past one. Which event freezes a version is the application's decision; the numbering is not. A record edited in
 * place, a message for one, keeps its former states with `revise()` instead.
 *
 * Going back rewrites no history: the version being worked on is frozen first, so nothing is lost, and the state of
 * the past version becomes the next number. It takes the right `VersionRestoreGuard` checks.
 *
 * The personal fields `PersonalFields` names follow the `PersonalFieldPolicy`: left out of the version by default,
 * sealed by a `VersionCipher`, or kept. Going back keeps the values the record holds for a field the version left
 * out, opens a sealed one with the cipher its algorithm names, and is refused for a version an erasure redacted, or
 * older than one.
 */
final readonly class Versions
{
    public const int DEFAULT_LIST_LIMIT = 50;

    /**
     * The key of a sealed value in the state of a version.
     */
    public const string SEALED = '@sealed';

    /**
     * The key, beside `SEALED`, of the algorithm that sealed the value; a value sealed before it has none.
     */
    public const string ALGORITHM = '@algorithm';

    /**
     * The ciphers that open a sealed value, by the algorithm they name: the one in place first, then the former ones.
     *
     * @var array<string, VersionCipher>
     */
    private array $openers;

    /**
     * @param iterable<VersionCipher> $formerCiphers the ciphers of the algorithms the versions were sealed with before
     *                                               the one in place: they open, and never seal
     *
     * @throws InvalidVersionedState when the policy seals and no cipher is given, or a cipher names its algorithm
     *                               wrongly or as another one does
     */
    public function __construct(
        private EntityManagerInterface $manager,
        private ClockInterface $clock,
        private VersionRestoreGuard $guard,
        private PersonalFields $personalFields = new NoPersonalFields(),
        private PersonalFieldPolicy $policy = PersonalFieldPolicy::Exclude,
        private ?VersionCipher $cipher = null,
        iterable $formerCiphers = [],
    ) {
        if (PersonalFieldPolicy::Encrypt === $policy && !$cipher instanceof VersionCipher) {
            throw InvalidVersionedState::noCipher();
        }

        $openers = [];

        foreach ([$cipher, ...$formerCiphers] as $opener) {
            if (!$opener instanceof VersionCipher) {
                continue;
            }

            $algorithm = $opener->algorithm();

            if (1 !== preg_match('/\A[a-z0-9._-]{1,64}\z/', $algorithm)) {
                throw InvalidVersionedState::invalidAlgorithm($algorithm);
            }

            if (\array_key_exists($algorithm, $openers)) {
                throw InvalidVersionedState::duplicateAlgorithm($algorithm);
            }

            $openers[$algorithm] = $opener;
        }

        $this->openers = $openers;
    }

    /**
     * The frozen versions, the latest first. The next page starts before the last number of the page read, so that a
     * version written meanwhile neither repeats a line nor skips one.
     *
     * @param positive-int  $limit
     * @param ?positive-int $before the versions below this number only
     *
     * @return list<RecordVersion>
     */
    public function list(Versionable $entity, int $limit = self::DEFAULT_LIST_LIMIT, ?int $before = null): array
    {
        $criteria = Criteria::create()->orderBy(['number' => SortDirection::Descending])->setMaxResults($limit);

        foreach ($this->subject($entity) as $field => $value) {
            $criteria->andWhere(Criteria::expr()->eq($field, $value));
        }

        if (null !== $before) {
            $criteria->andWhere(Criteria::expr()->lt('number', $before));
        }

        return $this->manager->getRepository(RecordVersion::class)->matching($criteria)->getValues();
    }

    public function get(Versionable $entity, int $number): ?RecordVersion
    {
        return $this->manager->getRepository(RecordVersion::class)->findOneBy([...$this->subject($entity), 'number' => $number]);
    }

    public function isFrozen(Versionable $entity, int $number): bool
    {
        return $this->get($entity, $number) instanceof RecordVersion;
    }

    /**
     * Flushes what is pending, then freezes the version being worked on, or gives it back when it is frozen already;
     * `wrapInTransaction()` flushes the snapshot before it commits.
     *
     * @throws InvalidVersionedState when `versionedState()` names something the entity does not map
     */
    public function freeze(Versionable $entity): RecordVersion
    {
        return $this->manager->wrapInTransaction(function () use ($entity): RecordVersion {
            $this->manager->persist($entity);
            $this->manager->flush();

            $frozen = $this->get($entity, $entity->versionNumber());

            if ($frozen instanceof RecordVersion) {
                return $frozen;
            }

            $version = $this->snapshot($entity, $entity->versionNumber(), $entity->versionedState());
            $this->manager->persist($version);
            $entity->markVersionFrozen();

            return $version;
        });
    }

    /**
     * Changes a record edited in place, keeping what it held as a version when the change asks for it. The row is
     * locked and read again first: of two changes that meet, the second keeps the text of the first, and neither is
     * lost. Whatever was changed on the entity before the call and not flushed is therefore dropped.
     *
     * The former state takes the number the record was at, and the record moves to the next one; a version `freeze()`
     * wrote stands for it. Nothing is kept when the versioned state comes out the same. An exception of the change rolls
     * back and leaves the entity manager open, so that a refused text can be shown again: the change throws before it
     * alters the entity.
     *
     * @param Closure(): bool $change changes the entity, and tells whether the former state is kept
     *
     * @return ?RecordVersion the version kept, or null
     *
     * @throws EntityNotFoundException when the record was deleted meanwhile, or never saved
     * @throws InvalidVersionedState   when `versionedState()` names something the entity does not map
     */
    public function revise(Versionable $entity, Closure $change): ?RecordVersion
    {
        $connection = $this->manager->getConnection();
        $connection->beginTransaction();

        try {
            $this->lockAndRead($entity);
            $former = $entity->versionedState();
            $number = $entity->versionNumber();
            $frozen = $entity->isVersionFrozen();
            $author = $entity instanceof AttributedVersion ? $entity->versionAuthor() : null;
            $version = null;
            $keep = $change();
            $changed = $entity->versionedState() !== $former;

            if ($changed && $frozen) {
                $entity->forkVersion();
            } elseif ($changed && $keep) {
                $version = $this->snapshot($entity, $number, $former);

                if (null !== $author) {
                    $version->blameCreated($author);
                }

                $this->manager->persist($version);
                $entity->forkVersion();
            }

            $this->manager->flush();
            $connection->commit();
        } catch (Throwable $throwable) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $throwable;
        }

        return $version;
    }

    /**
     * Gives the versions of a record to the one that replaces it — a reply that opens a discussion of its own —, whose
     * number goes on from theirs; flushes. The one that replaces it has no version yet.
     */
    public function move(Versionable $from, Versionable $to): void
    {
        $this->manager->wrapInTransaction(function () use ($from, $to): void {
            while ($to->versionNumber() < $from->versionNumber()) {
                $to->forkVersion();
            }

            $old = $this->subject($from);
            $new = $this->subject($to);
            $this->manager->createQueryBuilder()
                ->update(RecordVersion::class, 'v')
                ->set('v.subjectTable', ':newTable')
                ->set('v.subjectId', ':newId')
                ->where('v.subjectTable = :oldTable AND v.subjectId = :oldId')
                ->setParameter('newTable', $new['subjectTable'])
                ->setParameter('newId', $new['subjectId'])
                ->setParameter('oldTable', $old['subjectTable'])
                ->setParameter('oldId', $old['subjectId'])
                ->getQuery()
                ->execute();
        });

        Forget::after([$this->manager], [[$this->manager, RecordVersion::class]], static fn (object $entity): bool => $entity instanceof RecordVersion);
    }

    /**
     * Goes back to a past version: its state becomes the next number, and flushes.
     *
     * @throws UnknownVersion        when the record has no such frozen version
     * @throws VersionErased         when an erasure redacted the version, or a later one of the record
     * @throws VersionRestoreDenied  when the guard refuses it, or an exception of the guard's own
     * @throws InvalidVersionedState when the version holds a sealed field and no cipher is given
     */
    public function restore(Versionable $entity, int $number): void
    {
        $this->guard->check($entity, $number);
        $version = $this->get($entity, $number) ?? throw UnknownVersion::of($entity::class, $entity->versionSubjectId(), $number);

        if ($version->isRedacted()) {
            throw VersionErased::redacted($entity::class, $entity->versionSubjectId(), $number);
        }

        if ($this->isErasedAfter($entity, $number)) {
            throw VersionErased::erasedRecord($entity::class, $entity->versionSubjectId(), $number);
        }

        $state = $this->reveal($entity, $version);

        $this->manager->wrapInTransaction(function () use ($entity, $state): void {
            $this->freeze($entity);
            $entity->applyVersionedState($state);
        });
    }

    /**
     * Locks the row and reads it again in one query; `EntityManager::refresh()` says nothing of a row that is gone.
     */
    private function lockAndRead(Versionable $entity): void
    {
        $identifier = $this->manager->getClassMetadata($entity::class)->getIdentifierValues($entity);
        $query = $this->manager->createQueryBuilder()->select('e')->from($entity::class, 'e');

        foreach ($identifier as $field => $value) {
            $query->andWhere(\sprintf('e.%1$s = :%1$s', $field))->setParameter($field, $value);
        }

        $found = $query->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        if ($entity !== $found) {
            throw EntityNotFoundException::fromClassNameAndIdentifier($entity::class, [$entity->versionSubjectId()]);
        }
    }

    /**
     * @param array<string, mixed> $state
     */
    private function snapshot(Versionable $entity, int $number, array $state): RecordVersion
    {
        $this->assertMapped($entity, $state);
        $subject = $this->subject($entity);

        return new RecordVersion($subject['subjectTable'], $subject['subjectId'], $number, $this->protect($entity, $subject, $number, $state), $this->clock->now());
    }

    /**
     * @return array{subjectTable: string, subjectId: string}
     */
    private function subject(Versionable $entity): array
    {
        $metadata = $this->manager->getClassMetadata($entity::class);

        return [
            'subjectTable' => $this->manager->getClassMetadata($metadata->rootEntityName)->getTableName(),
            'subjectId' => $entity->versionSubjectId(),
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function assertMapped(Versionable $entity, array $state): void
    {
        $metadata = $this->manager->getClassMetadata($entity::class);

        foreach (array_keys($state) as $field) {
            if (!$metadata->hasField($field) && !$metadata->hasAssociation($field)) {
                throw InvalidVersionedState::unmapped($entity::class, $field);
            }
        }
    }

    /**
     * The state to freeze, its personal fields left out, sealed or kept.
     *
     * @param array{subjectTable: string, subjectId: string} $subject
     * @param array<string, mixed>                           $state
     *
     * @return array<string, mixed>
     */
    private function protect(Versionable $entity, array $subject, int $number, array $state): array
    {
        if (PersonalFieldPolicy::Keep === $this->policy) {
            return $state;
        }

        foreach ($this->personalFields->of($entity::class) as $field) {
            if (!\array_key_exists($field, $state)) {
                continue;
            }

            if ($this->cipher instanceof VersionCipher && PersonalFieldPolicy::Encrypt === $this->policy) {
                $algorithm = $this->cipher->algorithm();
                $state[$field] = [
                    self::SEALED => $this->cipher->seal(json_encode($state[$field], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), $this->context($subject, $number, $field, $algorithm)),
                    self::ALGORITHM => $algorithm,
                ];
            } else {
                unset($state[$field]);
            }
        }

        return $state;
    }

    /**
     * The state to go back to: a sealed field opened, a personal field the version left out taken from the record.
     *
     * @return array<string, mixed>
     */
    private function reveal(Versionable $entity, RecordVersion $version): array
    {
        $state = $version->state();
        $current = null;

        foreach ($this->personalFields->of($entity::class) as $field) {
            if (!\array_key_exists($field, $state)) {
                $current ??= $entity->versionedState();

                if (\array_key_exists($field, $current)) {
                    $state[$field] = $current[$field];
                }

                continue;
            }

            $sealed = \is_array($state[$field]) ? ($state[$field][self::SEALED] ?? null) : null;

            if (!\is_string($sealed)) {
                continue;
            }

            $openers = $this->openers;

            if ([] === $openers) {
                throw InvalidVersionedState::sealed($entity::class, $field);
            }

            $subject = ['subjectTable' => $version->subjectTable(), 'subjectId' => $version->subjectId()];
            $algorithm = $state[$field][self::ALGORITHM] ?? null;

            if (null === $algorithm) {
                $plaintext = $this->openUnnamed($openers, $sealed, $this->context($subject, $version->number(), $field, null));
            } elseif (\is_string($algorithm) && \array_key_exists($algorithm, $openers)) {
                $plaintext = $openers[$algorithm]->open($sealed, $this->context($subject, $version->number(), $field, $algorithm));
            } else {
                throw InvalidVersionedState::unknownAlgorithm($entity::class, $field, \is_string($algorithm) ? $algorithm : get_debug_type($algorithm));
            }

            $state[$field] = json_decode($plaintext, true, 512, \JSON_THROW_ON_ERROR);
        }

        return $state;
    }

    /**
     * Opens a value sealed before its algorithm was written beside it, by the first cipher that opens it: each one
     * authenticates what it opens, so that another one's value fails rather than opening wrong.
     *
     * @param non-empty-array<string, VersionCipher> $openers
     *
     * @throws RuntimeException the last cipher's, when none opens the value
     */
    private function openUnnamed(array $openers, string $sealed, string $context): string
    {
        $last = array_pop($openers);

        foreach ($openers as $opener) {
            try {
                return $opener->open($sealed, $context);
            } catch (RuntimeException) {
                // Sealed by another cipher, or altered: when no cipher opens it, the last one's failure is thrown.
            }
        }

        return $last->open($sealed, $context);
    }

    private function isErasedAfter(Versionable $entity, int $number): bool
    {
        $subject = $this->subject($entity);
        $later = $this->manager->createQueryBuilder()
            ->select('COUNT(v.id)')
            ->from(RecordVersion::class, 'v')
            ->where('v.subjectTable = :table AND v.subjectId = :id AND v.number > :number AND v.redactedAt IS NOT NULL')
            ->setParameter('table', $subject['subjectTable'])
            ->setParameter('id', $subject['subjectId'])
            ->setParameter('number', $number)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($later) && $later > 0;
    }

    /**
     * The associated data of a sealed value. With its algorithm, it starts `phil_record_version.v2|<algorithm>|`, which
     * no context of a value sealed before, `phil_record_version|…`, can spell.
     *
     * @param array{subjectTable: string, subjectId: string} $subject
     */
    private function context(array $subject, int $number, string $field, ?string $algorithm): string
    {
        $prefix = null === $algorithm ? 'phil_record_version' : 'phil_record_version.v2|'.$algorithm;

        return \sprintf('%s|%s|%s|%d|%s', $prefix, $subject['subjectTable'], $subject['subjectId'], $number, $field);
    }
}
