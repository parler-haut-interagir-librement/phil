<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Contract\RequestStore;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Domain\Model\RequestRecord;

/**
 * The requests in the table `phil_guardian_consent_request`. A request is removed by a `DELETE` whose count of rows
 * says which of two answers to it won; no record stays managed, so that the identity map never contradicts it.
 */
final readonly class DoctrineRequestStore implements RequestStore
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    #[Override]
    public function get(string $id): ?ConsentRequest
    {
        $record = $this->entities->find(RequestRecord::class, $id);

        return $record instanceof RequestRecord ? $this->read($record) : null;
    }

    #[Override]
    public function save(ConsentRequest $request): void
    {
        $record = RequestRecord::of($request);
        $this->entities->persist($record);

        // A flush that fails closes the entity manager, which forgets the record with the rest.
        $this->entities->flush();
        $this->entities->detach($record);
    }

    #[Override]
    public function consume(string $id): bool
    {
        return 1 === $this->entities->createQuery(\sprintf('DELETE FROM %s request WHERE request.id = :id', RequestRecord::class))
            ->setParameter('id', $id)
            ->execute();
    }

    #[Override]
    public function ofMember(MemberId $member): array
    {
        return $this->list('request.member = :subject', $member->value);
    }

    #[Override]
    public function ofGuardian(GuardianId $guardian): array
    {
        return $this->list('request.guardian = :subject', $guardian->value);
    }

    #[Override]
    public function expiredBy(DateTimeImmutable $before, int $limit): array
    {
        /** @var list<RequestRecord> $records */
        $records = $this->entities->createQuery(\sprintf('SELECT request FROM %s request WHERE request.expiresAt <= :before ORDER BY request.expiresAt ASC, request.id ASC', RequestRecord::class))
            ->setParameter('before', $before, 'datetime_utc_immutable')
            ->setMaxResults($limit)
            ->getResult();

        return array_map($this->read(...), $records);
    }

    /**
     * @return list<ConsentRequest>
     */
    private function list(string $condition, string $subject): array
    {
        /** @var list<RequestRecord> $records */
        $records = $this->entities->createQuery(\sprintf('SELECT request FROM %s request WHERE %s ORDER BY request.requestedAt ASC, request.id ASC', RequestRecord::class, $condition))
            ->setParameter('subject', $subject)
            ->getResult();

        return array_map($this->read(...), $records);
    }

    private function read(RequestRecord $record): ConsentRequest
    {
        $this->entities->detach($record);

        return $record->toRequest();
    }
}
