<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Meeting;

/**
 * The meetings and their attendance in Doctrine: each write is flushed before the method returns. A member is
 * compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineMeetingRepository implements MeetingRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Meeting
    {
        return $this->entityManager->find(Meeting::class, $id);
    }

    #[Override]
    public function save(Meeting $meeting): void
    {
        $this->entityManager->persist($meeting);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Meeting $meeting): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(Attendance::class, 'a')
            ->where('a.meetingId = :meeting')
            ->setParameter('meeting', $meeting->id())
            ->getQuery()
            ->execute();
        $this->entityManager->remove($meeting);
        $this->entityManager->flush();
    }

    #[Override]
    public function ofGroup(string $groupId, int $limit): array
    {
        /** @var list<Meeting> */
        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(Meeting::class, 'm')
            ->where('m.groupId = :group')
            ->setParameter('group', $groupId)
            ->orderBy('m.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function attendanceOf(string $meetingId, string $occurrence, string $member): ?Attendance
    {
        $attendance = $this->entityManager->find(Attendance::class, ['meetingId' => $meetingId, 'occurrence' => $occurrence, 'member' => $member]);

        return $attendance?->member() === $member ? $attendance : null;
    }

    #[Override]
    public function attendance(string $meetingId, string $occurrence, int $limit, int $offset): array
    {
        /** @var list<Attendance> */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Attendance::class, 'a')
            ->where('a.meetingId = :meeting')
            ->andWhere('a.occurrence = :occurrence')
            ->setParameter('meeting', $meetingId)
            ->setParameter('occurrence', $occurrence)
            ->orderBy('a.member')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function saveAttendance(Attendance $attendance): void
    {
        $this->entityManager->persist($attendance);
        $this->entityManager->flush();
    }

    #[Override]
    public function attendanceOfMember(string $member, int $limit, int $offset): array
    {
        /** @var list<Attendance> */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Attendance::class, 'a')
            ->where('a.member = :member AND LENGTH(a.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('a.meetingId')
            ->addOrderBy('a.occurrence')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(Attendance::class, 'a')
            ->where('a.member = :member AND LENGTH(a.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }

    #[Override]
    public function replaceMember(string $member, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $replacement): int {
            $changed = $this->replace(Meeting::class, 'createdBy', $member, $replacement) + $this->replace(Attendance::class, 'recordedBy', $member, $replacement);
            $this->entityManager->clear();

            return $changed;
        });
    }

    /**
     * @param class-string $class
     */
    private function replace(string $class, string $property, string $member, string $replacement): int
    {
        /** @var int */
        return $this->entityManager->createQueryBuilder()
            ->update($class, 'r')
            ->set('r.'.$property, ':replacement')
            ->where(\sprintf('r.%1$s = :member AND LENGTH(r.%1$s) = LENGTH(:member)', $property))
            ->setParameter('replacement', $replacement)
            ->setParameter('member', $member)
            ->getQuery()
            ->execute();
    }
}
