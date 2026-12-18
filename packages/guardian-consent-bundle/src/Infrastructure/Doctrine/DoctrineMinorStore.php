<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Doctrine;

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
            'SELECT minor FROM %s minor WHERE minor.handoverNoticedAt IS NULL AND minor.consentAgeOn <= :date ORDER BY minor.consentAgeOn ASC, minor.member ASC',
            MinorRecord::class,
        ))
            ->setParameter('date', $date->toString())
            ->setMaxResults($limit)
            ->getResult();

        return array_map($this->read(...), $records);
    }

    private function read(MinorRecord $record): Minor
    {
        $this->entities->detach($record);

        return $record->toMinor();
    }
}
