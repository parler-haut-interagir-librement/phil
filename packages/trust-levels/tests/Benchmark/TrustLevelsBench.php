<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Benchmark;

use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\InMemoryPseudonymStore;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\Pseudonyms;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a request takes: a privilege checked on every page, an evaluation after each contribution, a pseudonym
 * worn, and a ladder read from configuration when a worker starts.
 *
 * @Groups({"trust-levels"})
 */
final class TrustLevelsBench
{
    private readonly TrustLevels $trust;

    private readonly Pseudonyms $pseudonyms;

    private readonly Activity $activity;

    private int $member = 0;

    public function __construct()
    {
        $clock = new MockClock('2026-12-01 10:00:00');
        $this->trust = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), $clock);
        $this->pseudonyms = new Pseudonyms($this->trust, new InMemoryPseudonymStore(), str_repeat('k', 32), $clock);
        $this->activity = new Activity(new DateTimeImmutable('2026-01-01'), ['approved_contributions' => 40, 'contributions_90d' => 25, 'upheld_reports_90d' => 0]);
        $this->trust->evaluate('member-0', $this->activity);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchAllows(): void
    {
        $this->trust->allows('member-0', Privilege::HIDE_CONTENT);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchEvaluateANewMember(): void
    {
        $this->trust->evaluate('member-'.++$this->member, $this->activity);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchMask(): void
    {
        $this->pseudonyms->mask('member-0', 'course:intro');
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchReadALadder(): void
    {
        TrustLadder::fromArray([
            'levels' => [
                ['name' => 'newcomer'],
                ['name' => 'basic', 'requires' => ['member_for' => 'P1D', 'at_least' => ['approved_contributions' => 1]], 'keeps' => []],
                ['name' => 'member', 'requires' => ['member_for' => 'P14D', 'at_least' => ['approved_contributions' => 10], 'at_most' => ['upheld_reports_90d' => 0]]],
                ['name' => 'leader', 'manual' => true],
            ],
            'privileges' => ['post_links' => 'basic', 'create_group' => 'member'],
        ]);
    }
}
