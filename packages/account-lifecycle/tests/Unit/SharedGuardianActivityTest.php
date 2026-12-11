<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use DateInterval;
use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\SharedGuardianActivity;
use Phil\AccountLifecycle\Tests\Fixtures\FrozenClock;
use Phil\AccountLifecycle\Tests\Fixtures\InMemoryAccountSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SharedGuardianActivity::class)]
final class SharedGuardianActivityTest extends TestCase
{
    private FrozenClock $clock;

    private InMemoryAccountSource $accounts;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock('2026-12-04T10:00:00+00:00');
        $this->accounts = new InMemoryAccountSource();
    }

    public function testAnAccountWithoutLinksIsNotExempt(): void
    {
        self::assertFalse(new SharedGuardianActivity($this->accounts, $this->clock)->exempts($this->account('a', '2020-01-01T00:00:00')));
    }

    public function testAnActiveGuardianExemptsTheChild(): void
    {
        $this->accounts->add($this->account('mother', '2026-12-01T00:00:00'));

        self::assertTrue(new SharedGuardianActivity($this->accounts, $this->clock)->exempts($this->child('mother')));
    }

    public function testAnActiveChildExemptsItsGuardian(): void
    {
        $this->accounts->add($this->account('child', '2026-12-01T00:00:00'));

        self::assertTrue(new SharedGuardianActivity($this->accounts, $this->clock)->exempts($this->guardian('child')));
    }

    public function testAnInactiveChildKeepsNothing(): void
    {
        $this->accounts->add($this->account('child', '2020-01-01T00:00:00'));

        self::assertFalse(new SharedGuardianActivity($this->accounts, $this->clock)->exempts($this->guardian('child')));
    }

    public function testALinkedAccountIsActiveUntilTheLastSecondOfThePolicysInactivity(): void
    {
        $rule = new SharedGuardianActivity($this->accounts, $this->clock);

        $this->accounts->add($this->account('mother', '2024-12-04T10:00:01'), $this->account('child', '2024-12-04T10:00:01'));
        self::assertTrue($rule->exempts($this->child('mother')));
        self::assertTrue($rule->exempts($this->guardian('child')));

        $this->accounts->add($this->account('mother', '2024-12-04T10:00:00'), $this->account('child', '2024-12-04T10:00:00'));
        self::assertFalse($rule->exempts($this->child('mother')));
        self::assertFalse($rule->exempts($this->guardian('child')));
    }

    public function testTheInactivityIsThePolicys(): void
    {
        $this->accounts->add($this->account('mother', '2026-06-01T00:00:00'));
        $rule = new SharedGuardianActivity($this->accounts, $this->clock, new LifecyclePolicy(new DateInterval('P6M')));

        self::assertFalse($rule->exempts($this->child('mother')));
    }

    public function testTheEndOfTheLinkedAccountsRelationCountsAsActivity(): void
    {
        $this->accounts->add(new AccountSnapshot('mother', new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, new DateTimeImmutable('2026-01-01T00:00:00+00:00')));

        self::assertTrue(new SharedGuardianActivity($this->accounts, $this->clock)->exempts($this->child('mother')));
    }

    public function testAnErasedLinkedAccountKeepsNothing(): void
    {
        $rule = new SharedGuardianActivity($this->accounts, $this->clock);

        self::assertFalse($rule->exempts($this->child('mother')));
        self::assertFalse($rule->exempts($this->guardian('child')));
    }

    public function testOneActiveLinkedAccountIsEnough(): void
    {
        $this->accounts->add($this->account('father', '2020-01-01T00:00:00'), $this->account('tutor', '2026-12-01T00:00:00'), $this->account('son', '2020-01-01T00:00:00'), $this->account('daughter', '2026-12-01T00:00:00'));
        $rule = new SharedGuardianActivity($this->accounts, $this->clock);

        self::assertTrue($rule->exempts($this->child('mother', 'father', 'tutor')));
        self::assertFalse($rule->exempts($this->child('mother', 'father')));
        self::assertTrue($rule->exempts($this->guardian('gone', 'son', 'daughter')));
        self::assertFalse($rule->exempts($this->guardian('gone', 'son')));
    }

    public function testAGuardianAndAWardBothCount(): void
    {
        $this->accounts->add($this->account('child', '2026-12-01T00:00:00'));
        $tutor = new AccountSnapshot('tutor', new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, guardians: ['nobody'], wards: ['child']);

        self::assertTrue(new SharedGuardianActivity($this->accounts, $this->clock)->exempts($tutor));
    }

    public function testTheLinkedAccountRuleKeepsAnInactiveLinkedAccountActive(): void
    {
        $this->accounts->add($this->account('mother', '2020-01-01T00:00:00', ['paying']), $this->account('father', '2020-01-01T00:00:00'));
        $rule = new SharedGuardianActivity($this->accounts, $this->clock, linkedAccountRule: new ExemptTags('paying'));

        self::assertTrue($rule->exempts($this->child('mother')));
        self::assertFalse($rule->exempts($this->child('father')));
    }

    public function testBorrowedActivityIsNotPassedOn(): void
    {
        // The father is kept by his active son, but that activity is not his own: it keeps no other child.
        $this->accounts->add(
            new AccountSnapshot('father', new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, wards: ['son', 'daughter']),
            $this->account('son', '2026-12-01T00:00:00'),
            new AccountSnapshot('mother', new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, guardians: ['grandmother']),
            $this->account('grandmother', '2026-12-01T00:00:00'),
        );
        $rule = new SharedGuardianActivity($this->accounts, $this->clock);

        self::assertTrue($rule->exempts($this->accounts->accounts['father']));
        self::assertFalse($rule->exempts($this->child('father')));
        self::assertFalse($rule->exempts($this->child('mother')));
    }

    /**
     * @param list<string> $tags
     */
    private function account(string $id, string $lastActivity, array $tags = []): AccountSnapshot
    {
        return new AccountSnapshot($id, new DateTimeImmutable($lastActivity.'+00:00'), true, tags: $tags);
    }

    private function child(string ...$guardians): AccountSnapshot
    {
        return new AccountSnapshot('daughter', new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, guardians: array_values($guardians));
    }

    private function guardian(string ...$wards): AccountSnapshot
    {
        return new AccountSnapshot('parent', new DateTimeImmutable('2020-01-01T00:00:00+00:00'), true, wards: array_values($wards));
    }
}
