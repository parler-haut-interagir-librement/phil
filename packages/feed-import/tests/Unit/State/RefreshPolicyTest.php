<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\State;

use DateTimeImmutable;
use DateTimeZone;
use Phil\FeedImport\Exception\InvalidLimits;
use Phil\FeedImport\Source\FailureKind;
use Phil\FeedImport\Source\FetchValidators;
use Phil\FeedImport\State\RefreshPolicy;
use Phil\FeedImport\State\SourceFailure;
use Phil\FeedImport\State\SourceState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RefreshPolicy::class)]
#[CoversClass(SourceState::class)]
#[CoversClass(SourceFailure::class)]
#[CoversClass(InvalidLimits::class)]
final class RefreshPolicyTest extends TestCase
{
    private function moment(int $seconds): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-05T00:00:00Z')->modify(\sprintf('+%d seconds', $seconds));
    }

    private function delay(RefreshPolicy $policy, SourceState $state): ?int
    {
        $next = $policy->nextAt($state);

        return $next instanceof DateTimeImmutable ? $next->getTimestamp() - $this->moment(0)->getTimestamp() : null;
    }

    private function read(int $unchanged = 0, ?int $ttl = null): SourceState
    {
        $state = new SourceState('a')->read([], new FetchValidators(), $this->moment(0), true, $ttl);

        for ($i = 0; $i < $unchanged; ++$i) {
            $state = $state->notModified(new FetchValidators(), $this->moment(0));
        }

        return $state;
    }

    private function failing(int $failures, ?DateTimeImmutable $retryAt = null): SourceState
    {
        $state = new SourceState('a');

        for ($i = 0; $i < $failures; ++$i) {
            $state = $state->failed(new SourceFailure(FailureKind::Unreachable, 'down', $this->moment(0)), $retryAt);
        }

        return $state;
    }

    public function testASourceNeverCheckedIsDue(): void
    {
        $policy = new RefreshPolicy();

        self::assertNull($policy->nextAt(null));
        self::assertNull($policy->nextAt(new SourceState('a')));
        self::assertTrue($policy->isDue(null, $this->moment(0)));
    }

    public function testAQuietFeedIsReadLessAndLessOften(): void
    {
        $policy = new RefreshPolicy(interval: 600, idle: 3_000);

        self::assertSame(600, $this->delay($policy, $this->read()));
        self::assertSame(1_200, $this->delay($policy, $this->read(1)));
        self::assertSame(2_400, $this->delay($policy, $this->read(2)));
        self::assertSame(3_000, $this->delay($policy, $this->read(3)));
        self::assertSame(3_000, $this->delay($policy, $this->read(40)));
    }

    public function testAChangeBringsTheIntervalBack(): void
    {
        $state = $this->read(5)->read([], new FetchValidators(), $this->moment(0), true, null);

        self::assertSame(0, $state->unchangedReads);
        self::assertSame(3_600, $this->delay(new RefreshPolicy(), $state));
    }

    public function testTheTtlOfTheFeedLengthensTheInterval(): void
    {
        $policy = new RefreshPolicy(interval: 600, idle: 3_000);

        self::assertSame(600, $this->delay($policy, $this->read(ttl: 300)));
        self::assertSame(1_800, $this->delay($policy, $this->read(ttl: 1_800)));
        // A ttl longer than the idle delay is still honoured, up to the longest delay.
        self::assertSame(7_200, $this->delay($policy, $this->read(1, 7_200)));
        self::assertSame(RefreshPolicy::MAX_SECONDS, $this->delay($policy, $this->read(ttl: 60_000_000)));
    }

    public function testAFailingSourceBacksOff(): void
    {
        $policy = new RefreshPolicy(retry: 300, backoff: 1_000);

        self::assertSame(300, $this->delay($policy, $this->failing(1)));
        self::assertSame(600, $this->delay($policy, $this->failing(2)));
        self::assertSame(1_000, $this->delay($policy, $this->failing(3)));
        self::assertSame(1_000, $this->delay($policy, $this->failing(30)));
    }

    public function testRetryAfterIsHonoured(): void
    {
        $policy = new RefreshPolicy(retry: 300);

        self::assertSame(5_000, $this->delay($policy, $this->failing(1, $this->moment(5_000))));
        self::assertSame(300, $this->delay($policy, $this->failing(1, $this->moment(100))));
        self::assertSame(300, $this->delay($policy, $this->failing(1, $this->moment(300))));
    }

    public function testIsDueComparesWithNow(): void
    {
        $policy = new RefreshPolicy(interval: 600);
        $state = $this->read();

        self::assertFalse($policy->isDue($state, $this->moment(599)));
        self::assertTrue($policy->isDue($state, $this->moment(600)));
        self::assertTrue($policy->isDue($state, $this->moment(601)));
    }

    /**
     * @return iterable<string, array{int, int, int, int, string}>
     */
    public static function invalid(): iterable
    {
        yield 'a short interval' => [59, 86_400, 300, 86_400, 'The interval of a refresh must be between 60 and 604800, 59 given.'];
        yield 'a long interval' => [604_801, 604_801, 300, 86_400, 'The interval of a refresh must be between 60 and 604800, 604801 given.'];
        yield 'a short idle delay' => [60, 59, 300, 86_400, 'The longest delay of a quiet feed must be between 60 and 604800, 59 given.'];
        yield 'a long idle delay' => [60, 604_801, 300, 86_400, 'The longest delay of a quiet feed must be between 60 and 604800, 604801 given.'];
        yield 'a short retry' => [3_600, 86_400, 59, 86_400, 'The first retry of a refresh must be between 60 and 604800, 59 given.'];
        yield 'a long retry' => [3_600, 86_400, 604_801, 86_400, 'The first retry of a refresh must be between 60 and 604800, 604801 given.'];
        yield 'a short backoff' => [3_600, 86_400, 300, 59, 'The longest retry of a refresh must be between 60 and 604800, 59 given.'];
        yield 'a long backoff' => [3_600, 86_400, 300, 604_801, 'The longest retry of a refresh must be between 60 and 604800, 604801 given.'];
        yield 'an idle delay below the interval' => [3_600, 3_599, 300, 86_400, 'The longest delay of a quiet feed must be between 3600 and 604800, 3599 given.'];
        yield 'a backoff below the retry' => [3_600, 86_400, 300, 299, 'The longest retry of a refresh must be between 300 and 604800, 299 given.'];
    }

    #[DataProvider('invalid')]
    public function testThePolicyIsBounded(int $interval, int $idle, int $retry, int $backoff, string $message): void
    {
        $this->expectException(InvalidLimits::class);
        $this->expectExceptionMessageIsOrContains($message);

        new RefreshPolicy($interval, $idle, $retry, $backoff);
    }

    public function testThePolicyAcceptsItsBounds(): void
    {
        $low = new RefreshPolicy(60, 60, 60, 60);
        $high = new RefreshPolicy(604_800, 604_800, 604_800, 604_800);

        self::assertSame([60, 60, 60, 60], [$low->interval, $low->idle, $low->retry, $low->backoff]);
        self::assertSame([604_800, 604_800, 604_800, 604_800], [$high->interval, $high->idle, $high->retry, $high->backoff]);
    }

    public function testAStateRemembersItsReadsAndFailures(): void
    {
        $validators = new FetchValidators('"v"');
        $state = new SourceState('a')->read(['id:x' => 'f'], $validators, $this->moment(10), true, 600);

        self::assertSame(['id:x' => 'f'], $state->seen);
        self::assertSame($validators, $state->validators);
        self::assertEquals($this->moment(10), $state->checkedAt);
        self::assertEquals($this->moment(10), $state->succeededAt);
        self::assertEquals($this->moment(10), $state->changedAt);
        self::assertSame(600, $state->ttl);
        self::assertSame(0, $state->unchangedReads);
        self::assertFalse($state->isFailing());

        $quiet = $state->read(['id:x' => 'f'], $validators, $this->moment(20), false, null);
        self::assertEquals($this->moment(10), $quiet->changedAt);
        self::assertEquals($this->moment(20), $quiet->checkedAt);
        self::assertSame(1, $quiet->unchangedReads);
        self::assertNull($quiet->ttl);

        $failure = new SourceFailure(FailureKind::Status, 'gone', $this->moment(30), 410);
        $failed = $quiet->failed($failure, $this->moment(99))->failed($failure);
        self::assertSame(['id:x' => 'f'], $failed->seen);
        self::assertSame($validators, $failed->validators);
        self::assertEquals($this->moment(30), $failed->checkedAt);
        self::assertEquals($this->moment(20), $failed->succeededAt);
        self::assertEquals($this->moment(10), $failed->changedAt);
        self::assertSame(1, $failed->unchangedReads);
        self::assertSame($failure, $failed->failure);
        self::assertSame(2, $failed->failures);
        self::assertNull($failed->retryAt);
        self::assertTrue($failed->isFailing());

        $back = $failed->notModified(new FetchValidators('"w"'), $this->moment(40));
        self::assertFalse($back->isFailing());
        self::assertSame(0, $back->failures);
        self::assertSame('"w"', $back->validators->etag);
        self::assertEquals($this->moment(40), $back->succeededAt);
        self::assertEquals($this->moment(10), $back->changedAt);
        self::assertSame(2, $back->unchangedReads);
        self::assertSame(['id:x' => 'f'], $back->seen);
        self::assertNull($back->ttl);
        self::assertSame(600, $state->notModified($validators, $this->moment(50))->ttl);
    }

    public function testTheDefaults(): void
    {
        $policy = new RefreshPolicy();
        $state = new SourceState('a');

        self::assertSame([3600, 86_400, 300, 86_400], [$policy->interval, $policy->idle, $policy->retry, $policy->backoff]);
        self::assertSame([0, 0, [], null, null], [$state->unchangedReads, $state->failures, $state->seen, $state->ttl, $state->retryAt]);
    }

    public function testTheIntervalLastsItsLengthWhenTheClocksGoBack(): void
    {
        $at = new DateTimeImmutable('2026-11-01T01:45:00-04:00')->setTimezone(new DateTimeZone('America/Toronto'));

        self::assertSame($at->getTimestamp() + 3_600, new RefreshPolicy(interval: 3_600)->nextAt(new SourceState('a', checkedAt: $at))?->getTimestamp());
    }
}
