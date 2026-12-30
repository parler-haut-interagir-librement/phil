<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CertificatesBundle\Domain\Contract\MemberRecords;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\Model\LearningActivity;
use Phil\CertificatesBundle\Domain\ValueObject\MemberId;

/**
 * The certificates and activities of a member, through the entity manager. The erasure is written by queries, as what an
 * awarded certificate says never changes; the certificates and activities loaded before it are detached.
 */
final readonly class DoctrineMemberRecords implements MemberRecords
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function certificatesOf(MemberId $member): array
    {
        return $this->entityManager->getRepository(Certificate::class)->findBy(['holder' => $member->value], ['awardedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function activitiesOf(MemberId $member): array
    {
        return $this->entityManager->getRepository(LearningActivity::class)->findBy(['member' => $member->value], ['completedAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function erase(MemberId $member): void
    {
        foreach ([...$this->certificatesOf($member), ...$this->activitiesOf($member)] as $record) {
            $this->entityManager->detach($record);
        }

        $this->entityManager->wrapInTransaction(function () use ($member): void {
            $this->entityManager->createQuery('DELETE FROM '.LearningActivity::class.' a WHERE a.member = :member')
                ->setParameter('member', $member->value)
                ->execute();
            $this->entityManager->createQuery('UPDATE '.Certificate::class." c SET c.recipientName = '', c.credential = '', c.holder = NULL, c.revocationReason = NULL, c.completion = NULL, c.listed = false WHERE c.holder = :member")
                ->setParameter('member', $member->value)
                ->execute();
        });
    }
}
