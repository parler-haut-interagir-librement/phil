<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\McpBundle\Domain\Approval\Approval;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Domain\Approval\ArgumentsFingerprint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Approval::class)]
final class ApprovalTest extends TestCase
{
    private const string REQUESTED = '2026-12-16 10:00:00';

    public function testAnApprovalWaitsFirst(): void
    {
        $approval = $this->approval();

        self::assertSame(ApprovalStatus::Pending, $approval->status());
        self::assertNull($approval->decidedAt());
        self::assertSame(ArgumentsFingerprint::of(['id' => 7]), $approval->fingerprint());
        self::assertTrue($approval->isOpenAt($this->at('10:14:59')));
        self::assertFalse($approval->use($this->at('10:01:00')));
    }

    public function testItExpiresAtItsTime(): void
    {
        $approval = $this->approval();

        self::assertFalse($approval->hasExpiredAt($this->at('10:14:59')));
        self::assertTrue($approval->hasExpiredAt($this->at('10:15:00')));
        self::assertFalse($approval->isOpenAt($this->at('10:15:00')));
        self::assertFalse($approval->approve($this->at('10:15:00')));
        self::assertFalse($approval->deny($this->at('10:15:00')));
        self::assertSame(ApprovalStatus::Pending, $approval->status());
    }

    public function testApprovedThenUsedOnce(): void
    {
        $approval = $this->approval();

        self::assertTrue($approval->approve($this->at('10:05:00')));
        self::assertSame(ApprovalStatus::Approved, $approval->status());
        self::assertEquals($this->at('10:05:00'), $approval->decidedAt());
        self::assertFalse($approval->deny($this->at('10:06:00')));
        self::assertFalse($approval->approve($this->at('10:06:00')));
        self::assertTrue($approval->isOpenAt($this->at('10:06:00')));

        self::assertTrue($approval->use($this->at('10:06:00')));
        self::assertSame(ApprovalStatus::Used, $approval->status());
        self::assertFalse($approval->isOpenAt($this->at('10:06:00')));
        self::assertFalse($approval->use($this->at('10:06:00')));
        self::assertEquals($this->at('10:05:00'), $approval->decidedAt());
    }

    public function testAnApprovalIsNotUsedOnceExpired(): void
    {
        $approval = $this->approval();
        $approval->approve($this->at('10:05:00'));

        self::assertFalse($approval->use($this->at('10:15:00')));
        self::assertSame(ApprovalStatus::Approved, $approval->status());
    }

    public function testDeniedForGood(): void
    {
        $approval = $this->approval();

        self::assertTrue($approval->deny($this->at('10:05:00')));
        self::assertSame(ApprovalStatus::Denied, $approval->status());
        self::assertEquals($this->at('10:05:00'), $approval->decidedAt());
        self::assertFalse($approval->approve($this->at('10:06:00')));
        self::assertFalse($approval->use($this->at('10:06:00')));
        self::assertTrue($approval->isOpenAt($this->at('10:06:00')));
    }

    public function testTheCallItIsFor(): void
    {
        $approval = $this->approval();
        $fingerprint = ArgumentsFingerprint::of(['id' => 7]);

        self::assertTrue($approval->isFor('events.cancel', $fingerprint, 'api_token:t1'));
        self::assertFalse($approval->isFor('events.delete', $fingerprint, 'api_token:t1'));
        self::assertFalse($approval->isFor('events.cancel', ArgumentsFingerprint::of(['id' => 8]), 'api_token:t1'));
        self::assertFalse($approval->isFor('events.cancel', $fingerprint, 'api_token:t2'));
    }

    public function testItsOwner(): void
    {
        $owned = new Approval('a1', 'events.cancel', [], 'oauth:ana', $this->at('10:00:00'), $this->at('10:15:00'), owner: 'ana');

        self::assertSame('ana', $owned->owner);
        self::assertTrue($owned->isOwnedBy('ana'));
        self::assertFalse($owned->isOwnedBy('anaïs'));
        self::assertFalse($owned->isOwnedBy(''));
        self::assertNull($this->approval()->owner);
        self::assertFalse($this->approval()->isOwnedBy(''));
    }

    private function approval(): Approval
    {
        return new Approval('a1', 'events.cancel', ['id' => 7], 'api_token:t1', $this->at('10:00:00'), $this->at('10:15:00'));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable(substr(self::REQUESTED, 0, 11).$time);
    }
}
