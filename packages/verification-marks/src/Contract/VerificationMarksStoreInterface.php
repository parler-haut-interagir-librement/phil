<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Contract;

use DateTimeImmutable;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;

/**
 * Where the marks and the pending domain challenges are kept. A revoked mark is kept too. The library checks every
 * identifier and every bound before it calls the store.
 */
interface VerificationMarksStoreInterface
{
    public function find(string $mark): ?Mark;

    /**
     * Records a mark; one with the same identifier is replaced.
     */
    public function save(Mark $mark): void;

    /**
     * Every mark of the subject, standing or revoked, in the order they were issued.
     *
     * @return list<Mark>
     */
    public function marksOf(SubjectRef $subject): array;

    /**
     * The standing mark of the subject of that kind and that claim, if there is one: there is one at most.
     */
    public function findStanding(SubjectRef $subject, Kind $kind, string $claim): ?Mark;

    public function countStanding(SubjectRef $subject): int;

    /**
     * The subjects that hold a standing mark of that kind, each once, in the order their first such mark was issued.
     *
     * @return list<SubjectRef>
     */
    public function subjectsWith(Kind $kind, int $limit, int $offset): array;

    /**
     * The standing marks whose proof the library checks, a link or a domain, last checked before that time, the oldest
     * check first.
     *
     * @return list<Mark>
     */
    public function provenCheckedBefore(DateTimeImmutable $before, int $limit): array;

    /**
     * Records a pending challenge; one of the same subject and domain is replaced.
     */
    public function saveChallenge(DomainChallenge $challenge): void;

    public function findChallenge(SubjectRef $subject, string $domain): ?DomainChallenge;

    public function deleteChallenge(SubjectRef $subject, string $domain): void;

    /**
     * The marks the member issued or revoked, in the order they were issued.
     *
     * @return list<Mark>
     */
    public function marksInvolving(string $member): array;

    /**
     * Removes every mark and every pending challenge of the subject.
     */
    public function forgetSubject(SubjectRef $subject): void;

    /**
     * Takes the member's name off every mark it issued or revoked, as Mark::withoutMember() does; the marks stay.
     */
    public function forgetMember(string $member): void;
}
