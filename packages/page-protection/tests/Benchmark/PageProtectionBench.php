<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryInclusions;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels;
use Phil\PageProtection\Protection;
use Phil\PageProtection\ProtectionDecider;
use Phil\Rules\Condition\Leaf;
use Symfony\Component\Clock\MockClock;

/**
 * The decisions a request takes: a page without protection, a protected page, and a page included by 255 others over 8
 * levels, 64 of them protected with a cascade.
 */
#[Groups('page-protection')]
final readonly class PageProtectionBench
{
    private ProtectionDecider $decider;

    private Viewer $viewer;

    public function __construct()
    {
        $since = new DateTimeImmutable('2026-12-01 00:00:00');
        $store = new InMemoryProtectionStore();
        $store->save(new Protection('page:protected', Gesture::Edit, 'autoconfirmed', 'Edit war', 'admin', $since));

        $inclusions = new InMemoryInclusions();
        $count = 0;

        // 8 levels of 32 including pages, 31 for the last: 255 in all, each page including one of the level below.
        for ($depth = 0; $depth < 8; ++$depth) {
            for ($i = 0; $i < ($depth < 7 ? 32 : 31); ++$i) {
                $page = 'page:'.(++$count);
                $inclusions = $inclusions->with(0 === $depth ? 'page:included' : 'page:'.(($depth - 1) * 32 + $i + 1), $page);

                if (1 === $count % 4) {
                    $store->save(new Protection($page, Gesture::Edit, 'autoconfirmed', 'Template', 'admin', $since, cascade: true));
                }
            }
        }

        $this->decider = new ProtectionDecider(
            $store,
            new Levels(
                Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
                Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
            ),
            new InMemoryEntitlements()->with('member-1', new Grant('trust:2', $since)),
            new MockClock('2026-12-03 12:00:00'),
            $inclusions,
        );
        $this->viewer = Viewer::member('member-1');
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchAPageWithoutProtection(): void
    {
        $this->decider->decide('page:open', Gesture::Edit, $this->viewer);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchAProtectedPage(): void
    {
        $this->decider->decide('page:protected', Gesture::Edit, $this->viewer);
    }

    #[Revs(100)]
    #[Iterations(5)]
    public function benchAPageIncludedByTwoHundredFiftyFiveOthers(): void
    {
        $this->decider->decide('page:included', Gesture::Edit, $this->viewer);
    }
}
