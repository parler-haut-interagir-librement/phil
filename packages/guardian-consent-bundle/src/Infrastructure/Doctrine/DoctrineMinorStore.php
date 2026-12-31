<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\Contract\MinorStore;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Phil\GuardianConsentBundle\Domain\Model\MinorRecord;

/**
 * The minors in the table `phil_guardian_consent_minor`. A record is detached once read or written, so that the
 * entity manager never serves a stale copy, and an application's flush never writes one.
 */
final readonly class DoctrineMinorStore implements MinorStore
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    #[Override]
    public function get(MemberId $member): ?Minor
    {
        $record = $this->entities->find(MinorRecord::class, $member->value);

        if (!$record instanceof MinorRecord) {
            return null;
        }

        $this->entities->detach($record);

        return $record->toMinor();
    }

    #[Override]
    public function save(Minor $minor): void
    {
        $record = $this->entities->find(MinorRecord::class, $minor->member->value);

        if ($record instanceof MinorRecord) {
            $record->update($minor);
        } else {
            $record = MinorRecord::of($minor);
            $this->entities->persist($record);
        }

        // A flush that fails closes the entity manager, which forgets the record with the rest.
        $this->entities->flush();
        $this->entities->detach($record);
    }

    #[Override]
    public function remove(MemberId $member): void
    {
        $this->entities->createQuery(\sprintf('DELETE FROM %s minor WHERE minor.member = :member', MinorRecord::class))
            ->setParameter('member', $member->value)
            ->execute();
    }

    #[Override]
    public function dueForHandover(CalendarDate $date, int $limit): array
    {
        /** @var list<MinorRecord> $records */
        $records = $this->entities->createQuery(\sprintf(
            // Where a NULL sorts differs between databases: a column says who was never tried.
            'SELECT minor, CASE WHEN minor.handoverTriedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN tried FROM %s minor WHERE minor.handoverNoticedAt IS NULL AND minor.handedOverAt IS NULL AND minor.consentAgeOn <= :date ORDER BY tried ASC, minor.handoverTriedAt ASC, minor.consentAgeOn ASC, minor.member ASC',
            MinorRecord::class,
        ))
            ->setParameter('date', $date->toString())
            ->setMaxResults($limit)
            ->getResult();

        return array_map($this->read(...), $records);
    }

    #[Override]
    public function claimHandover(Minor $minor, DateTimeImmutable $at): bool
    {
        $query = $this->entities->createQuery(\sprintf(
            'UPDATE %s minor SET minor.handoverTriedAt = :at WHERE minor.member = :member AND minor.consentAgeOn = :day AND minor.handoverNoticedAt IS NULL AND minor.handedOverAt IS NULL AND minor.handoverTriedAt %s',
            MinorRecord::class,
            $minor->handoverTriedAt instanceof DateTimeImmutable ? '= :read' : 'IS NULL',
        ))
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->setParameter('member', $minor->member->value)
            ->setParameter('day', $minor->consentAgeOn->toString());

        if ($minor->handoverTriedAt instanceof DateTimeImmutable) {
            $query->setParameter('read', $minor->handoverTriedAt, 'datetime_utc_immutable');
        }

        return 1 === $query->execute();
    }

    #[Override]
    public function markHandoverNoticed(MemberId $member, DateTimeImmutable $at): void
    {
        $this->entities->createQuery(\sprintf('UPDATE %s minor SET minor.handoverNoticedAt = :at WHERE minor.member = :member AND minor.handoverTriedAt = :at', MinorRecord::class))
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->setParameter('member', $member->value)
            ->execute();
    }

    private function read(MinorRecord $record): Minor
    {
        $this->entities->detach($record);

        return $record->toMinor();
    }
}
