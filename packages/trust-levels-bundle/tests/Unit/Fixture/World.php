<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Symfony\Component\Clock\MockClock;

/**
 * The default ladder in memory at a frozen moment, with an activity source the test fills.
 */
final readonly class World
{
    public TrustLevels $trust;

    public ListedActivities $activities;

    public Evaluations $evaluations;

    public function __construct()
    {
        $this->trust = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), new MockClock('2026-06-01 12:00:00 UTC'));
        $this->activities = new ListedActivities();
        $this->evaluations = new Evaluations($this->trust, $this->activities);
    }

    /**
     * Gives the member that many approved contributions, enough from one to reach the level "basic".
     */
    public function acts(string $member, int $approved): self
    {
        $this->activities->activities[$member] = new Activity(new DateTimeImmutable('2026-01-01 00:00:00 UTC'), ['approved_contributions' => $approved]);

        return $this;
    }
}
