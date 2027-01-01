<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Doctrine\ORM\Mapping\FieldMapping;
use Phil\GuardianConsent\Actor;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConsentProof;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Decision;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Domain\Exception\UnreadableRecord;
use Phil\GuardianConsentBundle\Domain\Model\MinorRecord;
use Phil\GuardianConsentBundle\Domain\Model\ProofRecord;
use Phil\GuardianConsentBundle\Domain\Model\RequestRecord;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Consents;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(MinorRecord::class)]
#[CoversClass(RequestRecord::class)]
#[CoversClass(ProofRecord::class)]
#[CoversClass(UnreadableRecord::class)]
final class RecordsTest extends TestCase
{
    private const string PROOF_ID = 'AAAAAAAAAAAAAAAAAAAAAA';

    private const string REQUEST_ID = 'BBBBBBBBBBBBBBBBBBBBBA';

    public function testTheModelsAreMapped(): void
    {
        self::assertSame([
            'member' => ['member_id', 255, false],
            'jurisdiction' => ['jurisdiction', 8, false],
            'consentAgeOn' => ['consent_age_on', 10, false],
            'registeredAt' => ['registered_at', null, false],
            'handoverNoticedAt' => ['handover_noticed_at', null, true],
            'handedOverAt' => ['handed_over_at', null, true],
            'handoverTriedAt' => ['handover_tried_at', null, true],
        ], $this->columns(MinorRecord::class));
        self::assertSame([
            'id' => ['id', 22, false],
            'member' => ['member_id', 255, false],
            'guardian' => ['guardian_id', 255, false],
            'guardianEmail' => ['guardian_email', 254, false],
            'features' => ['features', null, false],
            'notice' => ['notice', 64, false],
            'requestedAt' => ['requested_at', null, false],
            'expiresAt' => ['expires_at', null, false],
            'tokenHash' => ['token_hash', 81, false],
        ], $this->columns(RequestRecord::class));

        $widest = RequestRecord::of(new ConsentRequest(self::REQUEST_ID, new MemberId(str_repeat('m', 255)), new Guardian(new GuardianId(str_repeat('g', 255)), str_repeat('p', 64).'@'.str_repeat('e', 185).'.org'), [new Feature(str_repeat('f', 64))], new NoticeVersion(str_repeat('v', 64)), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:00 UTC'), str_repeat('h', 81)));
        self::assertSame([22, 255, 255, 254, 64, 81], array_map(strlen(...), [$widest->id, $widest->member, $widest->guardian, $widest->guardianEmail, $widest->notice, $widest->tokenHash]));
        self::assertSame([
            'sequence' => ['sequence', null, false],
            'id' => ['id', 22, false],
            'member' => ['member_id', 255, false],
            'feature' => ['feature', 64, false],
            'decision' => ['decision', 16, false],
            'actor' => ['actor', 16, false],
            'guardian' => ['guardian_id', 255, true],
            'notice' => ['notice', 64, true],
            'request' => ['request_id', 22, true],
            'recordedAt' => ['recorded_at', null, false],
        ], $this->columns(ProofRecord::class));
    }

    public function testAMinorReadsBackAsItWasKept(): void
    {
        $minor = new Minor(new MemberId('member-1'), 'CA-QC', CalendarDate::fromString('2028-03-10'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2028-03-10 05:00:00 UTC'), new DateTimeImmutable('2028-03-11 05:00:00 UTC'), new DateTimeImmutable('2028-03-10 04:00:00 UTC'));

        self::assertEquals($minor, MinorRecord::of($minor)->toMinor());
    }

    public function testAMinorRecordTakesTheStateOfTheSameMember(): void
    {
        $record = MinorRecord::of(new Minor(new MemberId('member-1'), 'CA-QC', CalendarDate::fromString('2028-03-10'), new DateTimeImmutable('2026-06-01 10:00:00 UTC')));
        $later = new Minor(new MemberId('member-1'), 'FR', CalendarDate::fromString('2029-01-02'), new DateTimeImmutable('2026-06-02 10:00:00 UTC'), new DateTimeImmutable('2029-01-02 05:00:00 UTC'), new DateTimeImmutable('2029-01-03 05:00:00 UTC'), new DateTimeImmutable('2029-01-02 04:00:00 UTC'));

        $record->update($later);

        self::assertEquals($later, $record->toMinor());
    }

    public function testAProofReadsBackAsItWasKept(): void
    {
        $guardian = new ConsentProof(self::PROOF_ID, new MemberId('member-1'), new Feature('messages'), Decision::Granted, Actor::Guardian, new GuardianId('guardian-1'), new NoticeVersion('2026-01'), self::REQUEST_ID, new DateTimeImmutable('2026-06-01 10:00:00 UTC'));
        $member = new ConsentProof(self::PROOF_ID, new MemberId('member-1'), new Feature('messages'), Decision::Revoked, Actor::Member, null, null, null, new DateTimeImmutable('2028-03-10 10:00:00 UTC'));

        self::assertEquals($guardian, ProofRecord::of($guardian)->toProof());
        self::assertEquals($member, ProofRecord::of($member)->toProof());
        self::assertNull(ProofRecord::of($member)->sequence);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function unreadableRows(): iterable
    {
        yield 'a minor with a date of another form' => [MinorRecord::TABLE, ['member_id' => 'member-1', 'jurisdiction' => 'CA-QC', 'consent_age_on' => '10/03/2028', 'registered_at' => '2026-06-01 10:00:00']];
        yield 'a request to an address that is none' => [RequestRecord::TABLE, self::request(['guardian_email' => 'nobody'])];
        yield 'a request for a feature that is not a name' => [RequestRecord::TABLE, self::request(['features' => '[5]'])];
        yield 'a proof of a feature that is not a name' => [ProofRecord::TABLE, self::proof(['feature' => 'Messages!'])];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('unreadableRows')]
    public function testARowTheLibraryRefusesIsUnreadable(string $table, array $row): void
    {
        $consents = new Consents();
        $consents->entities->getConnection()->insert($table, $row);

        try {
            match ($table) {
                MinorRecord::TABLE => $consents->minors->get(new MemberId('member-1')),
                RequestRecord::TABLE => $consents->requests->get(self::REQUEST_ID),
                default => $consents->proofs->ofMember(new MemberId('member-1')),
            };
            self::fail('The row was read.');
        } catch (UnreadableRecord $unreadableRecord) {
            self::assertStringStartsWith(\sprintf('A row of %s no longer reads as phil/guardian-consent keeps its records: ', $table), $unreadableRecord->getMessage());
            self::assertInstanceOf(InvalidConsent::class, $unreadableRecord->getPrevious());
            self::assertSame(0, $unreadableRecord->getCode());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unknownValues(): iterable
    {
        yield 'a decision' => [self::proof(['decision' => 'maybe'])];
        yield 'an actor' => [self::proof(['actor' => 'neighbour'])];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('unknownValues')]
    public function testAProofOfAnUnknownValueIsUnreadable(array $row): void
    {
        $consents = new Consents();
        $consents->entities->getConnection()->insert(ProofRecord::TABLE, $row);

        try {
            $consents->proofs->ofMember(new MemberId('member-1'));
            self::fail('The row was read.');
        } catch (UnreadableRecord $unreadableRecord) {
            self::assertInstanceOf(ValueError::class, $unreadableRecord->getPrevious());
        }
    }

    public function testTheFeaturesOfARequestAreReadAsAList(): void
    {
        $consents = new Consents();
        $consents->entities->getConnection()->insert(RequestRecord::TABLE, self::request(['features' => '{"first": "messages", "second": "public-profile"}']));

        $request = $consents->requests->get(self::REQUEST_ID);

        self::assertNotNull($request);
        self::assertSame(['messages', 'public-profile'], array_map(static fn (Feature $feature): string => $feature->name, $request->features));
        self::assertSame([0, 1], array_keys($request->features));
    }

    public function testAProofWithoutAGuardianOrANoticeReadsBackWithout(): void
    {
        $consents = new Consents();
        $consents->entities->getConnection()->insert(ProofRecord::TABLE, self::proof(['guardian_id' => null, 'notice' => null, 'request_id' => null]));

        $proof = $consents->proofs->ofMember(new MemberId('member-1'))[0];

        self::assertNull($proof->guardian);
        self::assertNull($proof->notice);
        self::assertNull($proof->requestId);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function request(array $changes): array
    {
        return [
            'id' => self::REQUEST_ID,
            'member_id' => 'member-1',
            'guardian_id' => 'guardian-1',
            'guardian_email' => 'parent@example.org',
            'features' => '["messages"]',
            'notice' => '2026-01',
            'requested_at' => '2026-06-01 10:00:00',
            'expires_at' => '2026-06-08 10:00:00',
            'token_hash' => 'hash',
            ...$changes,
        ];
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function proof(array $changes): array
    {
        return [
            'id' => self::PROOF_ID,
            'member_id' => 'member-1',
            'feature' => 'messages',
            'decision' => 'granted',
            'actor' => 'guardian',
            'guardian_id' => 'guardian-1',
            'notice' => '2026-01',
            'request_id' => self::REQUEST_ID,
            'recorded_at' => '2026-06-01 10:00:00',
            ...$changes,
        ];
    }

    /**
     * @param class-string $class
     *
     * @return array<string, array{string, int|null, bool}>
     */
    private function columns(string $class): array
    {
        return array_map(
            static fn (FieldMapping $field): array => [$field->columnName, $field->length, true === $field->nullable],
            Database::entityManager()->getClassMetadata($class)->fieldMappings,
        );
    }
}
