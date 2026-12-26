<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit;

use DateTimeImmutable;
use Phil\OwnershipTransfer\Exception\InvalidTransfer;
use Phil\OwnershipTransfer\Identifier;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(ResourceRef::class)]
#[CoversClass(Status::class)]
#[CoversClass(Transfer::class)]
#[CoversClass(NamedAdministrators::class)]
#[CoversClass(InvalidTransfer::class)]
final class ValuesTest extends TestCase
{
    public function testAResourceHasATypeAndAnIdentifier(): void
    {
        $resource = new ResourceRef('course-v2', 'Cours élémentaire 1');

        self::assertSame('course-v2', $resource->type);
        self::assertSame('Cours élémentaire 1', $resource->id);
        self::assertSame('course-v2:Cours élémentaire 1', $resource->key());
        self::assertEquals($resource, ResourceRef::fromKey('course-v2:Cours élémentaire 1'));
        self::assertTrue($resource->equals(new ResourceRef('course-v2', 'Cours élémentaire 1')));
        self::assertFalse($resource->equals(new ResourceRef('course', 'Cours élémentaire 1')));
        self::assertEquals(new ResourceRef('page', 'a:b'), ResourceRef::fromKey('page:a:b'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Group'];
        yield 'starting with a digit' => ['1group'];
        yield 'with a colon' => ['group:x'];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'with a line break at the end' => ["group\n"];
    }

    #[DataProvider('badTypes')]
    public function testAMalformedTypeIsRefused(string $type): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('The type of a resource is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.'));

        new ResourceRef($type, '1');
    }

    public function testATypeOfThirtyTwoCharactersIsTaken(): void
    {
        self::assertSame(str_repeat('a', 32), new ResourceRef(str_repeat('a', 32), '1')->type);
        self::assertSame('a_b-9', Identifier::name('a_b-9', 'A role'));
    }

    public function testAMalformedResourceIdentifierIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);

        new ResourceRef('group', 'ana@example.com');
    }

    public function testAKeyWithoutColonIsRefused(): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('The key of a resource is its type and its identifier, joined by ":".'));

        ResourceRef::fromKey('group');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'an email address' => ['ana@example.com'];
        yield 'a control character' => ["ana\u{0007}"];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xC3"];
    }

    #[DataProvider('badMembers')]
    public function testAMalformedMemberIsRefused(string $member): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('A member or a resource is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.'));

        Identifier::member($member);
    }

    public function testAMemberOf191BytesIsTaken(): void
    {
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
        self::assertSame(' ana ', Identifier::member(' ana '));
        // A letter whose UTF-8 holds a byte that, read alone, would be a control character.
        self::assertSame('Āna', Identifier::member('Āna'));
    }

    public function testATransferIsACanonicalUlid(): void
    {
        self::assertSame('01JEZZZZZZZZZZZZZZZZZZZZZZ', Identifier::transfer('01JEZZZZZZZZZZZZZZZZZZZZZZ'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTransfers(): iterable
    {
        yield 'lowercase' => ['01jezzzzzzzzzzzzzzzzzzzzzz'];
        yield 'too short' => ['01JEZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'too long' => ['01JEZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'over the largest time' => ['81JEZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'with a letter base 32 leaves out' => ['01JEZZZZZZZZZZZZZZZZZZZZZU'];
        yield 'with a line break at the end' => ["01JEZZZZZZZZZZZZZZZZZZZZZZ\n"];
    }

    #[DataProvider('badTransfers')]
    public function testAMalformedTransferIsRefused(string $transfer): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('A transfer is a ULID of 26 characters in uppercase base 32, as the library gives it.'));

        Identifier::transfer($transfer);
    }

    public function testAReasonIsTrimmedText(): void
    {
        self::assertSame("Request 12\n\tfrom the school", Identifier::reason("  Request 12\n\tfrom the school \n"));
        self::assertSame(str_repeat('é', 500), Identifier::reason(str_repeat('é', 500)));
        self::assertSame("Request 12\n\nfrom the\nschool", Identifier::reason("Request 12\r\n\r\nfrom the\rschool\r\n"));
        self::assertSame(str_repeat("é\n", 249).'éé', Identifier::reason(str_repeat("é\r\n", 249).'éé'));
        self::assertSame('Āna left', Identifier::reason('Āna left'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badReasons(): iterable
    {
        yield 'blank' => [" \n "];
        yield 'too long' => [str_repeat('é', 501)];
        yield 'a control character beside a line break' => ["Request\r\n\u{0007}12"];
        yield 'a control character' => ["Request\u{0000}12"];
        yield 'not UTF-8' => ["Request \xC3"];
    }

    #[DataProvider('badReasons')]
    public function testAMalformedReasonIsRefused(string $reason): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('A reason is 1 to 500 characters of text, without control characters other than line breaks and tabs.'));

        Identifier::reason($reason);
    }

    public function testOnlyAnAcceptedOrForcedTransferMovedTheResource(): void
    {
        self::assertTrue(Status::Accepted->moved());
        self::assertTrue(Status::Forced->moved());
        self::assertFalse(Status::Pending->moved());
        self::assertFalse(Status::Declined->moved());
        self::assertFalse(Status::Cancelled->moved());
        self::assertFalse(Status::Expired->moved());
    }

    public function testAnOfferIsPendingUntilItExpires(): void
    {
        $transfer = $this->offer();

        self::assertTrue($transfer->isPendingAt(new DateTimeImmutable('2026-12-12 09:59:59 UTC')));
        self::assertFalse($transfer->isPendingAt(new DateTimeImmutable('2026-12-12 10:00:00 UTC')));
        self::assertFalse($transfer->settled(Status::Declined, new DateTimeImmutable('2026-12-06 UTC'), 'bob')->isPendingAt(new DateTimeImmutable('2026-12-06 UTC')));
    }

    public function testASettledTransferKeepsWhatItWas(): void
    {
        $transfer = new Transfer('01JEZZZZZZZZZZZZZZZZZZZZZZ', new ResourceRef('group', 'g1'), 'ana', 'bob', 'editor', Status::Pending, new DateTimeImmutable('2026-12-05 10:00:00 UTC'), new DateTimeImmutable('2026-12-12 10:00:00 UTC'), null, null, 'Why');
        $at = new DateTimeImmutable('2026-12-06 08:00:00 UTC');

        $settled = $transfer->settled(Status::Accepted, $at, 'bob');

        self::assertEquals(new Transfer($transfer->id, $transfer->resource, 'ana', 'bob', 'editor', Status::Accepted, $transfer->offeredAt, $transfer->expiresAt, $at, 'bob', 'Why'), $settled);
        self::assertNull($transfer->settled(Status::Expired, $at, null)->settledBy);
    }

    public function testATransferInvolvesWhoGaveReceivedOrSettledIt(): void
    {
        $transfer = $this->offer()->settled(Status::Cancelled, new DateTimeImmutable('2026-12-06 UTC'), 'admin');

        self::assertTrue($transfer->involves('ana'));
        self::assertTrue($transfer->involves('bob'));
        self::assertTrue($transfer->involves('admin'));
        self::assertFalse($transfer->involves('cleo'));
    }

    public function testAForgottenMemberLeavesTheTransfer(): void
    {
        $transfer = $this->offer()->settled(Status::Accepted, new DateTimeImmutable('2026-12-06 UTC'), 'bob');

        $withoutBob = $transfer->withoutMember('bob');
        $withoutAna = $transfer->withoutMember('ana');

        self::assertEquals(new Transfer($transfer->id, $transfer->resource, 'ana', null, 'editor', Status::Accepted, $transfer->offeredAt, $transfer->expiresAt, $transfer->settledAt), $withoutBob);
        self::assertEquals(new Transfer($transfer->id, $transfer->resource, null, 'bob', 'editor', Status::Accepted, $transfer->offeredAt, $transfer->expiresAt, $transfer->settledAt, 'bob'), $withoutAna);
        self::assertEquals($transfer, $transfer->withoutMember('cleo'));
    }

    public function testATransferIsGivenAsPlainValues(): void
    {
        $forced = new Transfer('01JEZZZZZZZZZZZZZZZZZZZZZZ', new ResourceRef('group', 'g1'), null, 'bob', null, Status::Forced, new DateTimeImmutable('2026-12-05 10:00:00+00:00'), null, new DateTimeImmutable('2026-12-05 10:00:00+00:00'), 'admin', 'Request 12');

        self::assertSame([
            'id' => '01JEZZZZZZZZZZZZZZZZZZZZZZ',
            'resource' => 'group:g1',
            'from' => null,
            'to' => 'bob',
            'kept_role' => null,
            'status' => 'forced',
            'offered_at' => '2026-12-05T10:00:00+00:00',
            'expires_at' => null,
            'settled_at' => '2026-12-05T10:00:00+00:00',
            'settled_by' => 'admin',
            'reason' => 'Request 12',
        ], $forced->toArray());
        self::assertSame('2026-12-12T10:00:00+00:00', $this->offer()->toArray()['expires_at']);
        self::assertSame('ana', $this->offer()->toArray()['from']);
        self::assertSame('editor', $this->offer()->toArray()['kept_role']);
    }

    public function testTheDefaultPolicyNamesItsAdministratorsAndRoles(): void
    {
        $group = new ResourceRef('group', 'g1');
        $default = new NamedAdministrators();
        $named = new NamedAdministrators(['admin'], ['manager']);

        self::assertTrue($default->mayReceive($group, 'bob'));
        self::assertFalse($default->mayForce('admin', $group));
        self::assertTrue($default->mayKeep($group, 'editor'));
        self::assertTrue($default->mayKeep($group, 'viewer'));
        self::assertFalse($default->mayKeep($group, 'manager'));
        self::assertTrue($named->mayForce('admin', $group));
        self::assertFalse($named->mayForce('bob', $group));
        self::assertTrue($named->mayKeep($group, 'manager'));
        self::assertFalse($named->mayKeep($group, 'editor'));
    }

    private function offer(): Transfer
    {
        return new Transfer('01JEZZZZZZZZZZZZZZZZZZZZZZ', new ResourceRef('group', 'g1'), 'ana', 'bob', 'editor', Status::Pending, new DateTimeImmutable('2026-12-05 10:00:00+00:00'), new DateTimeImmutable('2026-12-12 10:00:00+00:00'));
    }
}
