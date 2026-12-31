<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Phil\GuardianConsent\Actor;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConsentProof;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Decision;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Domain\Model\MinorRecord;
use Phil\GuardianConsentBundle\Domain\Model\ProofRecord;
use Phil\GuardianConsentBundle\Domain\Model\RequestRecord;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The three stores on SQLite, held to the contracts of phil/guardian-consent: what they keep reads back, in the order
 * the library expects, and no record stays in the identity map after any call, a failed one included.
 */
#[CoversClass(DoctrineMinorStore::class)]
#[CoversClass(DoctrineRequestStore::class)]
#[CoversClass(DoctrineProofStore::class)]
#[CoversClass(MinorRecord::class)]
#[CoversClass(RequestRecord::class)]
#[CoversClass(ProofRecord::class)]
final class DoctrineStoresTest extends TestCase
{
    private EntityManagerInterface $entities;

    private DoctrineMinorStore $minors;

    private DoctrineRequestStore $requests;

    private DoctrineProofStore $proofs;

    protected function setUp(): void
    {
        $this->entities = Database::entityManager();
        $this->minors = new DoctrineMinorStore($this->entities);
        $this->requests = new DoctrineRequestStore($this->entities);
        $this->proofs = new DoctrineProofStore($this->entities);
    }

    public function testAMinorIsKeptReplacedAndRemoved(): void
    {
        $member = new MemberId('member-1');
        self::assertNull($this->minors->get($member));

        $minor = $this->minor('member-1', '2028-03-10');
        $this->minors->save($minor);
        $this->assertNothingManaged();
        self::assertEquals($minor, $this->minors->get($member));
        $this->assertNothingManaged();

        $noticed = $minor->withHandoverNoticed(new DateTimeImmutable('2028-03-10 05:00:00 UTC'));
        $this->minors->save($noticed);
        $this->assertNothingManaged();
        self::assertEquals($noticed, $this->minors->get($member));
        self::assertSame(1, $this->rows(MinorRecord::TABLE));

        $this->minors->remove($member);
        $this->minors->remove($member);
        self::assertNull($this->minors->get($member));
    }

    public function testTheMinorsDueForTheHandoverComeTheEarliestFirstUntilTheLimit(): void
    {
        $this->minors->save($this->minor('member-z', '2028-03-10'));
        $this->minors->save($this->minor('member-b', '2028-03-11'));
        $this->minors->save($this->minor('member-a', '2028-03-10'));
        $this->minors->save($this->minor('member-later', '2028-03-12'));
        $this->minors->save($this->minor('member-told', '2028-03-01')->withHandoverNoticed(new DateTimeImmutable('2028-03-01 05:00:00 UTC')));

        $due = $this->minors->dueForHandover(CalendarDate::fromString('2028-03-11'), 10);

        self::assertSame(['member-a', 'member-z', 'member-b'], array_map(static fn (Minor $minor): string => $minor->member->value, $due));
        self::assertSame(['member-a', 'member-z'], array_map(static fn (Minor $minor): string => $minor->member->value, $this->minors->dueForHandover(CalendarDate::fromString('2028-03-11'), 2)));
        $this->assertNothingManaged();
    }

    public function testTheMinorsAlreadyTriedComeAfterTheOthersTheOldestAttemptFirst(): void
    {
        $this->minors->save($this->minor('member-1', '2028-03-01')->withHandoverTried(new DateTimeImmutable('2028-03-10 05:00:00 UTC')));
        $this->minors->save($this->minor('member-2', '2028-03-02')->withHandoverTried(new DateTimeImmutable('2028-03-09 05:00:00 UTC')));
        $this->minors->save($this->minor('member-3', '2028-03-10'));
        $this->minors->save($this->minor('member-done', '2028-03-01')->withHandedOver(new DateTimeImmutable('2028-03-01 05:00:00 UTC')));

        self::assertSame(['member-3', 'member-2', 'member-1'], array_map(static fn (Minor $minor): string => $minor->member->value, $this->minors->dueForHandover(CalendarDate::fromString('2028-03-11'), 10)));
        $this->assertNothingManaged();
    }

    public function testAnAttemptIsClaimedOnceAndOnlyOnTheRecordRead(): void
    {
        $minor = $this->minor('member-1', '2028-03-10');
        // In another timezone, to be kept and compared in UTC.
        $first = new DateTimeImmutable('2028-03-10 06:00:00 Europe/Paris');
        $second = new DateTimeImmutable('2028-03-10 05:00:01 UTC');

        self::assertFalse($this->minors->claimHandover($minor, $first), 'No record is added.');
        self::assertNull($this->minors->get($minor->member));

        $this->minors->save($minor);
        $this->minors->save($this->minor('member-2', '2028-03-10'));
        self::assertTrue($this->minors->claimHandover($minor, $first));
        self::assertFalse($this->minors->claimHandover($minor, $second));
        self::assertEquals($minor->withHandoverTried($first), $this->minors->get($minor->member));
        self::assertNull($this->minors->get(new MemberId('member-2'))?->handoverTriedAt);
        self::assertTrue($this->minors->claimHandover($minor->withHandoverTried($first), $second));

        foreach ([$this->minor('member-1', '2028-03-11'), $minor->withHandedOver($second), $minor->withHandoverNoticed($second)] as $changed) {
            $this->minors->save($changed);
            self::assertFalse($this->minors->claimHandover($minor, $second));
            self::assertEquals($changed, $this->minors->get($minor->member));
        }

        $this->assertNothingManaged();
    }

    public function testANoticeIsRecordedForTheAttemptThatSentIt(): void
    {
        $minor = $this->minor('member-1', '2028-03-10');
        $at = new DateTimeImmutable('2028-03-10 06:00:00 Europe/Paris');

        $this->minors->markHandoverNoticed($minor->member, $at);
        self::assertNull($this->minors->get($minor->member));

        $this->minors->save($minor);
        $this->minors->save($this->minor('member-2', '2028-03-10')->withHandoverTried($at));
        $this->minors->markHandoverNoticed($minor->member, $at);
        self::assertEquals($minor, $this->minors->get($minor->member));

        $this->minors->claimHandover($minor, $at);
        $this->minors->markHandoverNoticed($minor->member, $at);
        self::assertEquals($minor->withHandoverTried($at)->withHandoverNoticed($at), $this->minors->get($minor->member));
        self::assertNull($this->minors->get(new MemberId('member-2'))?->handoverNoticedAt);
        $this->assertNothingManaged();
    }

    public function testAFailedWriteOfAMinorLeavesNothingManaged(): void
    {
        $this->entities->getConnection()->executeStatement('DROP TABLE '.MinorRecord::TABLE);

        try {
            $this->minors->save($this->minor('member-1', '2028-03-10'));
            self::fail('The minor was saved.');
        } catch (DbalException) {
            $this->assertNothingManaged();
        }
    }

    public function testARequestIsKeptAndConsumedOnce(): void
    {
        $request = $this->request('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-01 10:00:00', '2026-06-08 10:00:00');
        self::assertNull($this->requests->get($request->id));

        $this->requests->save($request);
        $this->assertNothingManaged();
        self::assertEquals($request, $this->requests->get($request->id));
        $this->assertNothingManaged();

        self::assertTrue($this->requests->consume($request->id));
        self::assertFalse($this->requests->consume($request->id));
        self::assertNull($this->requests->get($request->id));
    }

    public function testTheRequestsOfAMemberOrAGuardianComeTheEarliestSentFirst(): void
    {
        $this->requests->save($this->request('CCCCCCCCCCCCCCCCCCCCCA', 'member-1', 'guardian-1', '2026-06-02 10:00:00', '2026-06-09 10:00:00'));
        $this->requests->save($this->request('BBBBBBBBBBBBBBBBBBBBBA', 'member-1', 'guardian-2', '2026-06-01 10:00:00', '2026-06-08 10:00:00'));
        $this->requests->save($this->request('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-01 10:00:00', '2026-06-08 10:00:00'));
        $this->requests->save($this->request('DDDDDDDDDDDDDDDDDDDDDA', 'member-2', 'guardian-1', '2026-06-01 09:00:00', '2026-06-08 09:00:00'));

        self::assertSame(['AAAAAAAAAAAAAAAAAAAAAA', 'BBBBBBBBBBBBBBBBBBBBBA', 'CCCCCCCCCCCCCCCCCCCCCA'], $this->ids($this->requests->ofMember(new MemberId('member-1'))));
        self::assertSame(['DDDDDDDDDDDDDDDDDDDDDA', 'AAAAAAAAAAAAAAAAAAAAAA', 'CCCCCCCCCCCCCCCCCCCCCA'], $this->ids($this->requests->ofGuardian(new GuardianId('guardian-1'))));
        $this->assertNothingManaged();
    }

    public function testTheExpiredRequestsComeTheEarliestFirstUntilTheLimit(): void
    {
        $this->requests->save($this->request('CCCCCCCCCCCCCCCCCCCCCA', 'member-1', 'guardian-1', '2026-06-01 10:00:00', '2026-06-08 10:00:00'));
        $this->requests->save($this->request('BBBBBBBBBBBBBBBBBBBBBA', 'member-1', 'guardian-1', '2026-06-01 09:00:00', '2026-06-08 10:00:00'));
        $this->requests->save($this->request('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-05-30 10:00:00', '2026-06-06 10:00:00'));
        $this->requests->save($this->request('DDDDDDDDDDDDDDDDDDDDDA', 'member-1', 'guardian-1', '2026-06-01 10:00:01', '2026-06-08 10:00:01'));

        $before = new DateTimeImmutable('2026-06-08 12:00:00 Europe/Paris');

        self::assertSame(['AAAAAAAAAAAAAAAAAAAAAA', 'BBBBBBBBBBBBBBBBBBBBBA', 'CCCCCCCCCCCCCCCCCCCCCA'], $this->ids($this->requests->expiredBy($before, 10)));
        self::assertSame(['AAAAAAAAAAAAAAAAAAAAAA'], $this->ids($this->requests->expiredBy($before, 1)));
        $this->assertNothingManaged();
    }

    public function testAFailedWriteOfARequestLeavesNothingManaged(): void
    {
        $this->entities->getConnection()->executeStatement('DROP TABLE '.RequestRecord::TABLE);

        try {
            $this->requests->save($this->request('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-01 10:00:00', '2026-06-08 10:00:00'));
            self::fail('The request was saved.');
        } catch (DbalException) {
            $this->assertNothingManaged();
        }
    }

    public function testTheProofsComeInTheOrderTheyWereAdded(): void
    {
        $this->proofs->append($this->proof('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-02 10:00:00'));
        $this->proofs->append($this->proof('CCCCCCCCCCCCCCCCCCCCCA', 'member-1', 'guardian-2', '2026-06-01 10:00:00'));
        $this->proofs->append($this->proof('BBBBBBBBBBBBBBBBBBBBBA', 'member-2', 'guardian-1', '2026-06-01 10:00:00'));
        $this->assertNothingManaged();

        self::assertSame(['AAAAAAAAAAAAAAAAAAAAAA', 'CCCCCCCCCCCCCCCCCCCCCA'], $this->ids($this->proofs->ofMember(new MemberId('member-1'))));
        self::assertSame(['AAAAAAAAAAAAAAAAAAAAAA', 'BBBBBBBBBBBBBBBBBBBBBA'], $this->ids($this->proofs->ofGuardian(new GuardianId('guardian-1'))));
        self::assertEquals($this->proof('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-02 10:00:00'), $this->proofs->ofMember(new MemberId('member-1'))[0]);
        $this->assertNothingManaged();
    }

    public function testAMembersProofsAreRemovedAndAGuardianIsForgotten(): void
    {
        $this->proofs->append($this->proof('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-01 10:00:00'));
        $this->proofs->append($this->proof('BBBBBBBBBBBBBBBBBBBBBA', 'member-2', 'guardian-1', '2026-06-01 10:00:00'));
        $this->proofs->append($this->proof('CCCCCCCCCCCCCCCCCCCCCA', 'member-2', 'guardian-1', '2026-06-01 10:00:00'));
        $this->proofs->append($this->proof('DDDDDDDDDDDDDDDDDDDDDA', 'member-2', 'guardian-2', '2026-06-01 10:00:00'));

        self::assertSame(1, $this->proofs->removeMember(new MemberId('member-1')));
        self::assertSame(0, $this->proofs->removeMember(new MemberId('member-1')));
        self::assertSame(2, $this->proofs->forgetGuardian(new GuardianId('guardian-1')));
        self::assertSame(0, $this->proofs->forgetGuardian(new GuardianId('guardian-1')));

        self::assertSame([null, null, 'guardian-2'], array_map(static fn (ConsentProof $proof): ?string => $proof->guardian?->value, $this->proofs->ofMember(new MemberId('member-2'))));
        self::assertSame(['DDDDDDDDDDDDDDDDDDDDDA'], $this->ids($this->proofs->ofGuardian(new GuardianId('guardian-2'))));
        self::assertSame(3, $this->rows(ProofRecord::TABLE));
    }

    public function testAFailedWriteOfAProofLeavesNothingManaged(): void
    {
        $this->entities->getConnection()->executeStatement('DROP TABLE '.ProofRecord::TABLE);

        try {
            $this->proofs->append($this->proof('AAAAAAAAAAAAAAAAAAAAAA', 'member-1', 'guardian-1', '2026-06-01 10:00:00'));
            self::fail('The proof was appended.');
        } catch (DbalException) {
            $this->assertNothingManaged();
        }
    }

    private function assertNothingManaged(): void
    {
        $unitOfWork = $this->entities->getUnitOfWork();

        self::assertSame(0, $unitOfWork->size());
        self::assertSame([], $unitOfWork->getScheduledEntityInsertions());
    }

    private function rows(string $table): int
    {
        $count = $this->entities->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private function minor(string $member, string $consentAgeOn): Minor
    {
        return new Minor(new MemberId($member), 'CA-QC', CalendarDate::fromString($consentAgeOn), new DateTimeImmutable('2026-06-01 10:00:00 UTC'));
    }

    private function request(string $id, string $member, string $guardian, string $requestedAt, string $expiresAt): ConsentRequest
    {
        return new ConsentRequest($id, new MemberId($member), new Guardian(new GuardianId($guardian), 'parent@example.org'), [new Feature('messages'), new Feature('public-profile')], new NoticeVersion('2026-01'), new DateTimeImmutable($requestedAt.' UTC'), new DateTimeImmutable($expiresAt.' UTC'), 'hash');
    }

    private function proof(string $id, string $member, string $guardian, string $recordedAt): ConsentProof
    {
        return new ConsentProof($id, new MemberId($member), new Feature('messages'), Decision::Granted, Actor::Guardian, new GuardianId($guardian), new NoticeVersion('2026-01'), null, new DateTimeImmutable($recordedAt.' UTC'));
    }

    /**
     * @param list<ConsentRequest|ConsentProof> $records
     *
     * @return list<string>
     */
    private function ids(array $records): array
    {
        return array_map(static fn (ConsentRequest|ConsentProof $record): string => $record->id, $records);
    }
}
