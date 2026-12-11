<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use DateTimeImmutable;
use Phil\AccountLifecycle\AccountId;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\ExemptTags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountSnapshot::class)]
#[CoversClass(AccountId::class)]
#[CoversClass(ExemptTags::class)]
#[CoversClass(InvalidAccount::class)]
final class AccountSnapshotTest extends TestCase
{
    public function testInactivityCountsFromTheLastActivity(): void
    {
        $activity = new DateTimeImmutable('2024-05-01');

        self::assertSame($activity, new AccountSnapshot('a', $activity, true)->inactiveSince());
        self::assertSame($activity, new AccountSnapshot('a', $activity, true, new DateTimeImmutable('2024-04-30'))->inactiveSince());
        self::assertSame($activity, new AccountSnapshot('a', $activity, true, new DateTimeImmutable('2024-05-01'))->inactiveSince());
    }

    public function testInactivityCountsFromTheEndOfARelationThatCameLater(): void
    {
        $ended = new DateTimeImmutable('2024-06-01');

        self::assertSame($ended, new AccountSnapshot('a', new DateTimeImmutable('2024-05-01'), true, $ended)->inactiveSince());
    }

    public function testTagsAreKeptOnceAndInOrder(): void
    {
        $account = new AccountSnapshot('a', new DateTimeImmutable(), true, tags: ['admin', 'admin', 'paying']);

        self::assertSame(['admin', 'paying'], $account->tags);
        self::assertTrue($account->hasTag('paying'));
        self::assertFalse($account->hasTag('service'));
    }

    public function testThirtyTwoTagsAreTheMost(): void
    {
        $tags = array_map(static fn (int $i): string => 't'.$i, range(1, 32));

        self::assertCount(32, new AccountSnapshot('a', new DateTimeImmutable(), true, tags: $tags)->tags);

        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: an account carries 32 tags at most; got 33.');
        new AccountSnapshot('a', new DateTimeImmutable(), true, tags: [...$tags, 't33']);
    }

    public function testGuardiansAreKeptOnceAndInOrder(): void
    {
        $account = new AccountSnapshot('child', new DateTimeImmutable(), true, guardians: ['mother', 'mother', 'father', 'mother']);

        self::assertSame(['mother', 'father'], $account->guardians);
        self::assertSame([], new AccountSnapshot('a', new DateTimeImmutable(), true)->guardians);
    }

    public function testEightGuardiansAreTheMost(): void
    {
        $guardians = array_map(static fn (int $i): string => 'g'.$i, range(1, 8));

        self::assertCount(8, new AccountSnapshot('a', new DateTimeImmutable(), true, guardians: $guardians)->guardians);

        $this->expectExceptionMessageIsOrContains('Invalid account: an account names 8 guardians at most; got 9.');
        new AccountSnapshot('a', new DateTimeImmutable(), true, guardians: [...$guardians, 'g9']);
    }

    public function testAnAccountIsNotItsOwnGuardian(): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: account "child" cannot be its own guardian.');
        new AccountSnapshot('child', new DateTimeImmutable(), true, guardians: ['mother', 'child']);
    }

    public function testAGuardianIdentifierFollowsTheRulesOfAnIdentifier(): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: an account identifier holds no control character.');
        new AccountSnapshot('child', new DateTimeImmutable(), true, guardians: ["mother\n"]);
    }

    public function testWardsAreKeptOnceAndInOrder(): void
    {
        $account = new AccountSnapshot('mother', new DateTimeImmutable(), true, wards: ['son', 'son', 'daughter', 'son']);

        self::assertSame(['son', 'daughter'], $account->wards);
        self::assertSame([], new AccountSnapshot('a', new DateTimeImmutable(), true)->wards);
    }

    public function testThirtyTwoWardsAreTheMost(): void
    {
        $wards = array_map(static fn (int $i): string => 'w'.$i, range(1, 32));

        self::assertCount(32, new AccountSnapshot('a', new DateTimeImmutable(), true, wards: $wards)->wards);

        $this->expectExceptionMessageIsOrContains('Invalid account: an account names 32 wards at most; got 33.');
        new AccountSnapshot('a', new DateTimeImmutable(), true, wards: [...$wards, 'w33']);
    }

    public function testAnAccountIsNotItsOwnWard(): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: account "mother" cannot be its own ward.');
        new AccountSnapshot('mother', new DateTimeImmutable(), true, wards: ['son', 'mother']);
    }

    public function testAWardIdentifierFollowsTheRulesOfAnIdentifier(): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: an account identifier holds no control character.');
        new AccountSnapshot('mother', new DateTimeImmutable(), true, wards: ["son\n"]);
    }

    public function testAnIdentifierHoldsUpTo255Bytes(): void
    {
        self::assertSame(str_repeat('é', 127).'a', AccountId::check(str_repeat('é', 127).'a'));
        self::assertSame('0', AccountId::check('0'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidIdentifiers(): iterable
    {
        yield 'empty' => ['', 'an account identifier holds 1 to 255 bytes; got 0'];
        yield 'too long' => [str_repeat('a', 256), 'an account identifier holds 1 to 255 bytes; got 256'];
        yield 'NUL' => ["a\0b", 'an account identifier holds no control character'];
        yield 'new line' => ["a\n", 'an account identifier holds no control character'];
        yield 'unit separator' => ["\x1F", 'an account identifier holds no control character'];
        yield 'delete' => ["a\x7F", 'an account identifier holds no control character'];
    }

    #[DataProvider('invalidIdentifiers')]
    public function testAnInvalidIdentifierIsRefused(string $id, string $message): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: '.$message.'.');
        new AccountSnapshot($id, new DateTimeImmutable(), true);
    }

    public function testExemptTagsExemptsAnAccountCarryingOneOfThem(): void
    {
        $rule = new ExemptTags('service', 'admin');
        $at = new DateTimeImmutable();

        self::assertTrue($rule->exempts(new AccountSnapshot('a', $at, true, tags: ['member', 'admin'])));
        self::assertTrue($rule->exempts(new AccountSnapshot('a', $at, true, tags: ['service'])));
        self::assertFalse($rule->exempts(new AccountSnapshot('a', $at, true, tags: ['member'])));
        self::assertFalse(new ExemptTags()->exempts(new AccountSnapshot('a', $at, true, tags: ['admin'])));
    }
}
