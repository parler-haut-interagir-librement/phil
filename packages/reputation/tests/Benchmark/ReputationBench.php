<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Benchmark;

use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a request takes: a recognition given on a contribution, a standing read beside a member's name, a history
 * read from a long ledger, and rules read from configuration when a worker starts.
 *
 * @Groups({"reputation"})
 */
final class ReputationBench
{
    private readonly Reputation $reputation;

    private readonly MockClock $clock;

    private int $voter = 0;

    public function __construct()
    {
        $this->clock = new MockClock('2026-12-01 10:00:00');
        $this->reputation = new Reputation(ReputationRules::default(), new InMemoryReputationStore(), $this->clock);

        // A member recognized 2 000 times over 100 days, 20 times a day by 20 different peers.
        for ($day = 0; $day < 100; ++$day) {
            for ($peer = 0; $peer < 20; ++$peer) {
                $this->reputation->recognize('helpful', 'peer-'.$peer, 'veteran', 'answer:'.$day);
            }

            $this->clock->modify('+1 day');
        }
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchRecognizeANewMember(): void
    {
        $this->reputation->recognize('helpful', 'voter-'.++$this->voter, 'member-'.$this->voter, 'answer:1');
    }

    /**
     * @Revs(100)
     *
     * @Iterations(5)
     */
    public function benchStandingOfALongLedger(): void
    {
        $this->reputation->standingOf('veteran');
    }

    /**
     * @Revs(100)
     *
     * @Iterations(5)
     */
    public function benchHistoryOfALongLedger(): void
    {
        $this->reputation->historyOf('veteran', 50);
    }

    /**
     * @Revs(1000)
     *
     * @Iterations(5)
     */
    public function benchReadRules(): void
    {
        ReputationRules::fromArray([
            'daily_cap' => 200,
            'timezone' => 'America/Toronto',
            'kinds' => ['helpful' => 10, 'accepted' => ['points' => 15, 'capped' => false], 'edit_approved' => 2],
        ]);
    }
}
