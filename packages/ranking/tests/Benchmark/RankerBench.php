<?php

declare(strict_types=1);

namespace Phil\Ranking\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Ranking\Entry;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;

/**
 * The hot paths of a busy community: sorting a hundred thousand entries — the most one call accepts by default — by
 * the hot and best sorts, and computing the keys of ten thousand entries one by one, as a batch refresh does.
 */
final readonly class RankerBench
{
    private Ranker $ranker;

    private DateTimeImmutable $now;

    /** @var list<Entry> */
    private array $entries;

    public function __construct()
    {
        $this->ranker = new Ranker();
        $this->now = new DateTimeImmutable('2027-03-02T10:00:00Z');
        $start = $this->now->getTimestamp();
        $entries = [];

        for ($i = 0; $i < 100_000; ++$i) {
            $published = $this->now->setTimestamp($start - ($i * 37) % 604_800);
            $entries[] = new Entry('entry-'.$i, ($i * 13) % 500, ($i * 7) % 120, $published, $published->modify('+'.($i % 72).' hours'), $i % 5_000);
        }

        $this->entries = $entries;
    }

    public function benchRankAHundredThousandByHot(): int
    {
        return \count($this->ranker->rank(Sort::Hot, $this->entries, $this->now));
    }

    public function benchRankAHundredThousandByBest(): int
    {
        return \count($this->ranker->rank(Sort::Best, $this->entries, $this->now));
    }

    public function benchRefreshTenThousandActiveKeys(): float
    {
        $sum = 0.0;

        for ($i = 0; $i < 10_000; ++$i) {
            $sum += $this->ranker->key(Sort::Active, $this->entries[$i], $this->now);
        }

        return $sum;
    }
}
