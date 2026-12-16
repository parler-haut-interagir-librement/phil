<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\VerificationMarks\Contract\VerificationMarksStoreInterface;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists;

/**
 * A store another request always beats to a new mark, as the unique index of the Doctrine store answers it: the read
 * found nothing, the insert meets the mark saved meanwhile.
 */
final readonly class RacingStore implements VerificationMarksStoreInterface
{
    public function __construct(
        private VerificationMarksStoreInterface $store,
    ) {
    }

    #[Override]
    public function find(string $mark): ?Mark
    {
        return $this->store->find($mark);
    }

    #[Override]
    public function save(Mark $mark): void
    {
        if (!$this->store->find($mark->id) instanceof Mark) {
            throw StandingMarkExists::for($mark->subject->key(), $mark->kind->value);
        }

        $this->store->save($mark);
    }

    #[Override]
    public function marksOf(SubjectRef $subject): array
    {
        return $this->store->marksOf($subject);
    }

    #[Override]
    public function findStanding(SubjectRef $subject, Kind $kind, string $claim): ?Mark
    {
        return $this->store->findStanding($subject, $kind, $claim);
    }

    #[Override]
    public function countStanding(SubjectRef $subject): int
    {
        return $this->store->countStanding($subject);
    }

    #[Override]
    public function subjectsWith(Kind $kind, int $limit, int $offset): array
    {
        return $this->store->subjectsWith($kind, $limit, $offset);
    }

    #[Override]
    public function provenCheckedBefore(DateTimeImmutable $before, int $limit): array
    {
        return $this->store->provenCheckedBefore($before, $limit);
    }

    #[Override]
    public function saveChallenge(DomainChallenge $challenge): void
    {
        $this->store->saveChallenge($challenge);
    }

    #[Override]
    public function findChallenge(SubjectRef $subject, string $domain): ?DomainChallenge
    {
        return $this->store->findChallenge($subject, $domain);
    }

    #[Override]
    public function deleteChallenge(SubjectRef $subject, string $domain): void
    {
        $this->store->deleteChallenge($subject, $domain);
    }

    #[Override]
    public function marksInvolving(string $member): array
    {
        return $this->store->marksInvolving($member);
    }

    #[Override]
    public function forgetSubject(SubjectRef $subject): void
    {
        $this->store->forgetSubject($subject);
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->store->forgetMember($member);
    }
}
