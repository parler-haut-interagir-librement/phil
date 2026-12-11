<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\Listings\Criteria;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Domain\WideningSearch;
use Phil\MatchmakingBundle\Domain\WideningStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WideningSearch::class)]
#[CoversClass(WideningStep::class)]
#[CoversClass(InvalidQuery::class)]
#[UsesClass(PartnerQuery::class)]
#[UsesClass(PlacePreference::class)]
final class WideningSearchTest extends TestCase
{
    private DateTimeImmutable $since;

    protected function setUp(): void
    {
        $this->since = new DateTimeImmutable('2026-12-09T12:00:00Z');
    }

    public function testAStepRunsOnceItsWaitHasPassedInWholeMinutes(): void
    {
        $search = new WideningSearch($this->since, 20, $this->step(0), $this->step(30), $this->step(30), $this->step(120));

        self::assertCount(1, $search->stepsAt($this->since->modify('+29 minutes 59 seconds')));
        self::assertCount(3, $search->stepsAt($this->since->modify('+30 minutes')));
        self::assertSame([$search->steps[0], $search->steps[1], $search->steps[2], $search->steps[3]], $search->stepsAt($this->since->modify('+2 hours')));
        self::assertSame(20, $search->limit);
        self::assertSame($this->since, $search->waitingSince);
    }

    public function testStepsGivenByNameAreKeptInOrderAsAList(): void
    {
        $first = $this->step(0);
        $second = $this->step(10);
        $search = new WideningSearch($this->since, 1, ...['near' => $first, 'online' => $second]);

        self::assertSame([$first, $second], $search->steps);
    }

    public function testNoStepRunsBeforeTheSearchStarted(): void
    {
        self::assertSame([], new WideningSearch($this->since, 1, $this->step(1))->stepsAt($this->since->modify('-1 hour')));
    }

    public function testAStepWaitsNoMinutesByDefault(): void
    {
        self::assertSame(0, new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::online()))->afterMinutes);
    }

    #[TestWith([0])]
    #[TestWith([10_080])]
    public function testTheWaitIsKeptWithinBounds(int $minutes): void
    {
        self::assertSame($minutes, $this->step($minutes)->afterMinutes);
    }

    #[TestWith([-1])]
    #[TestWith([10_081])]
    public function testAWaitOutOfBoundsIsRefused(int $minutes): void
    {
        $this->expectExceptionObject(InvalidQuery::because(\sprintf('A step of a widening search waits 0 to 10080 minutes; %d is out of bounds.', $minutes)));

        $this->step($minutes);
    }

    public function testFiveStepsAtMost(): void
    {
        self::assertCount(5, new WideningSearch($this->since, 1, ...array_fill(0, 5, $this->step(0)))->steps);

        $this->expectExceptionObject(InvalidQuery::because('A widening search has 1 to 5 steps; 6 is out of bounds.'));

        new WideningSearch($this->since, 1, ...array_fill(0, 6, $this->step(0)));
    }

    public function testAtLeastOneStep(): void
    {
        $this->expectExceptionObject(InvalidQuery::because('A widening search has 1 to 5 steps; 0 is out of bounds.'));

        new WideningSearch($this->since, 1);
    }

    public function testAStepNeverWaitsLessThanTheOneBefore(): void
    {
        $this->expectExceptionObject(InvalidQuery::because('Each step of a widening search waits at least as long as the one before it.'));

        new WideningSearch($this->since, 1, $this->step(0), $this->step(60), $this->step(59));
    }

    #[TestWith([1])]
    #[TestWith([100])]
    public function testTheLimitIsKeptWithinBounds(int $limit): void
    {
        self::assertSame($limit, new WideningSearch($this->since, $limit, $this->step(0))->limit);
    }

    #[TestWith([0])]
    #[TestWith([101])]
    public function testALimitOutOfBoundsIsRefused(int $limit): void
    {
        $this->expectExceptionObject(InvalidQuery::because(\sprintf('A search shows 1 to 100 partners; %d is out of bounds.', $limit)));

        new WideningSearch($this->since, $limit, $this->step(0));
    }

    private function step(int $minutes): WideningStep
    {
        return new WideningStep(new PartnerQuery(Criteria::of(), PlacePreference::online()), $minutes);
    }
}
