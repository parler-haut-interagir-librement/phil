<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Tests\Unit\Ticket;

use ArrayIterator;
use DateTimeImmutable;
use Phil\Checkin\CheckIn;
use Phil\Checkin\CheckInDesk;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\CredentialStatus;
use Phil\Checkin\DeviceId;
use Phil\Checkin\InMemoryCheckInLedger;
use Phil\Checkin\ScanOutcome;
use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\Tests\Unit\Fixture\FrozenClock;
use Phil\QrAttendance\Tests\Unit\Fixture\ServerRevocations;
use Phil\QrAttendance\Ticket\RevocationList;
use Phil\QrAttendance\Ticket\SignedTicketIssuer;
use Phil\QrAttendance\Ticket\SignedTicketResolver;
use Phil\QrAttendance\Ticket\SigningKey;
use Phil\QrAttendance\Ticket\TicketPayload;
use Phil\QrAttendance\Ticket\VerifyingKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SignedTicketIssuer::class)]
#[CoversClass(SignedTicketResolver::class)]
#[CoversClass(RevocationList::class)]
final class SignedTicketTest extends TestCase
{
    private SigningKey $key;

    private SignedTicketIssuer $issuer;

    private SignedTicketResolver $resolver;

    protected function setUp(): void
    {
        $this->key = SigningKey::generate('k1');
        $this->issuer = new SignedTicketIssuer($this->key);
        $this->resolver = new SignedTicketResolver([$this->key->verifyingKey()]);
    }

    public function testACodeIsReadBackToItsCredentialWithoutItsLabel(): void
    {
        $credential = Credential::of('R-7', 'Élise', [CheckpointId::of('room-a')], new DateTimeImmutable('@1000'), new DateTimeImmutable('@2000'), 2);

        $code = $this->issuer->issue($credential);
        $read = $this->resolver->resolve($code);

        self::assertStringStartsWith('T1~k1~', $code->value);
        self::assertStringNotContainsString('lise', $code->value);
        self::assertInstanceOf(Credential::class, $read);
        self::assertSame('R-7', $read->id);
        self::assertNull($read->label);
        self::assertEquals([CheckpointId::of('room-a')], $read->checkpoints);
        self::assertSame(1000, $read->validFrom?->getTimestamp());
        self::assertSame(2000, $read->validUntil?->getTimestamp());
        self::assertSame(2, $read->maxEntries);
        self::assertSame(CredentialStatus::Active, $read->status);
    }

    public function testTheCodeIsTheDocumentedParts(): void
    {
        $credential = Credential::of('A');
        [$prefix, $keyId, $payload, $signature] = explode('~', $this->issuer->issue($credential)->value);

        self::assertSame('T1', $prefix);
        self::assertSame('k1', $keyId);
        self::assertSame(TicketPayload::encode($credential), Base64Url::decode($payload));
        self::assertTrue($this->key->verifyingKey()->verifies("phil/qr-attendance ticket v1\0k1\0".TicketPayload::encode($credential), (string) Base64Url::decode($signature)));
    }

    public function testTheMessageNamesItsPurposeAndKey(): void
    {
        self::assertSame("phil/qr-attendance ticket v1\0k9\0bytes", SignedTicketIssuer::message('k9', 'bytes'));
    }

    public function testRefusesACodeLongerThanACredentialCode(): void
    {
        $checkpoints = array_map(static fn (int $i): CheckpointId => CheckpointId::of(str_repeat('c', 63).\chr(65 + $i)), range(0, 15));

        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A signed ticket code is at most 512 bytes: fewer or shorter checkpoints, or a shorter identifier.');

        $this->issuer->issue(Credential::of('A', checkpoints: $checkpoints));
    }

    public function testACodeOfExactly512BytesIsIssuedAndRead(): void
    {
        // "T1~k1~", "~" and 86 characters of signature leave 419 characters of base64: a payload of 314 bytes.
        $checkpoints = array_map(static fn (int $i): CheckpointId => CheckpointId::of(str_repeat('c', 63).\chr(65 + $i)), range(0, 3));
        $checkpoints[] = CheckpointId::of(str_repeat('d', 314 - \strlen(TicketPayload::encode(Credential::of('xyz', checkpoints: $checkpoints))) - 1));
        $credential = Credential::of('xyz', checkpoints: $checkpoints);

        $code = $this->issuer->issue($credential);

        self::assertSame(314, \strlen(TicketPayload::encode($credential)));
        self::assertSame(512, \strlen($code->value));
        self::assertSame('xyz', $this->resolver->resolve($code)?->id);
    }

    public function testRefusesARevokedCredential(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A revoked credential gets no signed ticket.');

        $this->issuer->issue(Credential::of('A', status: CredentialStatus::Revoked));
    }

    public function testARevokedTicketComesBackRevokedWithItsTerms(): void
    {
        $resolver = new SignedTicketResolver([$this->key->verifyingKey()], new RevocationList(['A']));
        $credential = Credential::of('A', checkpoints: [CheckpointId::of('door')], validFrom: new DateTimeImmutable('@10'), validUntil: new DateTimeImmutable('@20'), maxEntries: 4);

        $read = $resolver->resolve($this->issuer->issue($credential));
        $other = $resolver->resolve($this->issuer->issue(Credential::of('B')));

        self::assertSame(CredentialStatus::Revoked, $read?->status);
        self::assertSame('A', $read->id);
        self::assertEquals([CheckpointId::of('door')], $read->checkpoints);
        self::assertSame(10, $read->validFrom?->getTimestamp());
        self::assertSame(20, $read->validUntil?->getTimestamp());
        self::assertSame(4, $read->maxEntries);
        self::assertSame(CredentialStatus::Active, $other?->status);
    }

    public function testAnEmptyRevocationListRevokesNothing(): void
    {
        self::assertFalse(new RevocationList()->isRevoked('A'));
        self::assertTrue(new RevocationList(new ArrayIterator(['A', 'B']))->isRevoked('B'));
        self::assertFalse(new RevocationList(['A'])->isRevoked('a'));
    }

    public function testAReplacedKeyStillReadsItsCodes(): void
    {
        $next = SigningKey::generate('k2');
        $resolver = new SignedTicketResolver([$next->verifyingKey(), $this->key->verifyingKey()]);

        self::assertSame('A', $resolver->resolve($this->issuer->issue(Credential::of('A')))?->id);
        self::assertSame('B', $resolver->resolve(new SignedTicketIssuer($next)->issue(Credential::of('B')))?->id);
    }

    /**
     * @return iterable<string, array{callable(string): string}>
     */
    public static function alterations(): iterable
    {
        yield 'another prefix' => [static fn (string $code): string => 'T2'.substr($code, 2)];
        yield 'no prefix' => [static fn (string $code): string => substr($code, 3)];
        yield 'a part more' => [static fn (string $code): string => $code.'~x'];
        yield 'a part less' => [static fn (string $code): string => substr($code, 0, (int) strrpos($code, '~'))];
        yield 'another key name' => [static fn (string $code): string => 'T1~k2'.substr($code, 5)];
        yield 'a payload not in base64' => [static fn (string $code): string => preg_replace('/^(T1~k1~)[^~]+/', '$1@@', $code) ?? ''];
        yield 'a signature not in base64' => [static fn (string $code): string => preg_replace('/~[^~]+$/', '~@@', $code) ?? ''];
        yield 'a signature cut short' => [static fn (string $code): string => substr($code, 0, -2)];
        yield 'a byte of the payload changed' => [static function (string $code): string {
            $parts = explode('~', $code);
            $payload = (string) Base64Url::decode($parts[2]);
            $payload[2] = 'B';
            $parts[2] = Base64Url::encode($payload);

            return implode('~', $parts);
        }];
    }

    /**
     * @param callable(string): string $alter
     */
    #[DataProvider('alterations')]
    public function testAnAlteredCodeIsNotKnown(callable $alter): void
    {
        $code = $this->issuer->issue(Credential::of('A'))->value;

        self::assertNull($this->resolver->resolve(CredentialCode::of($alter($code))));
    }

    public function testACodeSignedByAnotherKeyOfTheSameNameIsNotKnown(): void
    {
        $code = new SignedTicketIssuer(SigningKey::generate('k1'))->issue(Credential::of('A'));

        self::assertNull($this->resolver->resolve($code));
    }

    public function testASignedPayloadThatIsNotACredentialIsNotKnown(): void
    {
        $payload = "\x01\x00";
        $code = 'T1~k1~'.Base64Url::encode($payload).'~'.Base64Url::encode($this->key->sign(SignedTicketIssuer::message('k1', $payload)));

        self::assertNull($this->resolver->resolve(CredentialCode::of($code)));
    }

    public function testTheApplicationsOwnCodesAreLeftToTheNextResolver(): void
    {
        self::assertNull($this->resolver->resolve(CredentialCode::of('TICKET-12345')));
        self::assertNull($this->resolver->resolve(CredentialCode::of('T1~')));
    }

    public function testRefusesNoKey(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A signed ticket resolver holds 1 to 16 verifying keys.');

        new SignedTicketResolver([]);
    }

    public function testHoldsSixteenKeysButNotSeventeen(): void
    {
        $keys = array_map(static fn (int $i): VerifyingKey => SigningKey::generate('k'.$i)->verifyingKey(), range(1, 17));
        new SignedTicketResolver(\array_slice($keys, 0, 16));

        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('A signed ticket resolver holds 1 to 16 verifying keys.');

        new SignedTicketResolver($keys);
    }

    public function testRefusesAKeyNameGivenTwice(): void
    {
        $this->expectException(InvalidQrAttendance::class);
        $this->expectExceptionMessageIs('The verifying key "k1" is given twice.');

        new SignedTicketResolver([$this->key->verifyingKey(), SigningKey::generate('k1')->verifyingKey()]);
    }

    public function testTheDeskAdmitsASignedTicketOnceAndRefusesARevokedOne(): void
    {
        $ledger = new InMemoryCheckInLedger();
        $clock = new FrozenClock();
        $door = CheckpointId::of('door');
        $device = DeviceId::of('gate-1');
        $desk = new CheckInDesk(new SignedTicketResolver([$this->key->verifyingKey()], new RevocationList(['R-2'])), $ledger, $clock);

        $code = $this->issuer->issue(Credential::of('R-1'));

        self::assertSame(ScanOutcome::Admitted, $desk->scan($code, $door, $device)->outcome);
        self::assertSame(ScanOutcome::AlreadyAdmitted, $desk->scan($code, $door, $device)->outcome);
        self::assertSame(ScanOutcome::Revoked, $desk->scan($this->issuer->issue(Credential::of('R-2')), $door, $device)->outcome);
    }

    /**
     * A ticket revoked, the network cut, the scan refused (CVE-2026-127138 of pretix: a revocation bypassed offline).
     */
    public function testARevokedTicketIsRefusedWithTheNetworkCutFromTheListCopiedBefore(): void
    {
        $server = new ServerRevocations(['R-2']);
        $copy = new RevocationList($server->revoked);
        $ledger = new InMemoryCheckInLedger();
        $desk = new CheckInDesk(new SignedTicketResolver([$this->key->verifyingKey()], $copy), $ledger, new FrozenClock());
        $server->cut = true;

        $result = $desk->scan($this->issuer->issue(Credential::of('R-2')), CheckpointId::of('door'), DeviceId::of('gate-1'));

        self::assertSame(ScanOutcome::Revoked, $result->outcome);
        self::assertSame(0, $result->attendance->entries);
        self::assertSame([ScanOutcome::Revoked], array_map(static fn (CheckIn $checkIn): ScanOutcome => $checkIn->outcome, $ledger->all()));
    }

    public function testAListThatCannotBeReadAdmitsNobody(): void
    {
        $server = new ServerRevocations();
        $ledger = new InMemoryCheckInLedger();
        $desk = new CheckInDesk(new SignedTicketResolver([$this->key->verifyingKey()], $server), $ledger, new FrozenClock());
        $server->cut = true;

        try {
            $desk->scan($this->issuer->issue(Credential::of('R-1')), CheckpointId::of('door'), DeviceId::of('gate-1'));
            self::fail('A ticket was read without its revocation list.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The network is cut.', $runtimeException->getMessage());
        }

        self::assertSame([], $ledger->all());
    }
}
