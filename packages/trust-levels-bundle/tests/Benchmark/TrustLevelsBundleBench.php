<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Benchmark;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;
use Phil\TrustLevelsBundle\Infrastructure\Moderation\TrustLevelsTrustedHiders;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a request and a scheduled run take, over the Doctrine store on SQLite in memory: whether a member may hide
 * a content, one evaluation that changes nothing, and a run over 1,000 members.
 */
#[Groups('trust-levels-bundle')]
final readonly class TrustLevelsBundleBench
{
    private TrustLevelsTrustedHiders $hiders;

    private Evaluations $evaluations;

    private MemberId $member;

    public function __construct()
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TrustTables::configure($connection->createSchemaManager()->introspectSchema())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $trust = new TrustLevels(TrustLadder::default(), new DbalTrustStore($connection), new MockClock('2026-12-02 10:00:00 UTC'));
        $activities = new class implements ActivitySourceInterface {
            public function activityOf(string $member): Activity
            {
                return new Activity(new DateTimeImmutable('2026-01-01 00:00:00 UTC'), ['approved_contributions' => 3, 'contributions_90d' => 30]);
            }

            public function members(?string $after, int $limit): array
            {
                $from = null === $after ? 0 : (int) substr($after, 7) + 1;

                return array_map(static fn (int $n): string => 'member-'.$n, range($from, min(999, $from + $limit - 1)));
            }
        };
        $this->evaluations = new Evaluations($trust, $activities);
        $this->evaluations->evaluateAll();

        $this->hiders = new TrustLevelsTrustedHiders($trust);
        $this->member = MemberId::of('member-500');
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchCanHide(): void
    {
        $this->hiders->canHide($this->member);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchEvaluate(): void
    {
        $this->evaluations->evaluate('member-500');
    }

    #[Revs(5)]
    #[Iterations(5)]
    public function benchEvaluateAll(): void
    {
        $this->evaluations->evaluateAll();
    }
}
