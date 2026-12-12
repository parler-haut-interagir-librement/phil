<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Infrastructure;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\AuditNotifier;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Infrastructure\Profiler\AuditDataCollector;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAuditRows;
use Phil\AuditBundle\Tests\Unit\Fixture\JsonSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(AuditDataCollector::class)]
final class ProfilerTest extends TestCase
{
    public function testTheRowsOfARequestAreCollectedLateWithoutTheirPayload(): void
    {
        $inner = new class implements AuditNotifier {
            /** @var list<int> */
            public array $sequences = [];

            public function recorded(AuditRow $row): void
            {
                $this->sequences[] = $row->sequence;
            }
        };
        $collector = new AuditDataCollector($inner);
        $trail = new AuditTrail(new InMemoryAuditRows(), new JsonSerializer(), new MockClock('2026-12-12 09:00 UTC'), notifier: $collector);
        $row = $trail->record('orders', ['secret' => 'commitment'], Facts::of('order.paid', 'acct-7', Subject::of('order', 'o-1'), 'shop-a'));
        $collector->collect(new Request(), new Response());
        self::assertSame([], $collector->rows(), 'Collected late only.');

        $trail->record('orders', []);
        $collector->lateCollect();

        self::assertSame('phil_audit', $collector->getName());
        self::assertSame(2, $collector->count());
        self::assertSame([
            'segment' => 'orders',
            'sequence' => 1,
            'kind' => 'event',
            'recorded_at' => '2026-12-12T09:00:00.000000Z',
            'action' => 'order.paid',
            'actor' => 'acct-7',
            'subject' => 'order:o-1',
            'tenant' => 'shop-a',
            'hash' => $row->hash,
        ], $collector->rows()[0]);
        self::assertSame([null, null, null], [$collector->rows()[1]['action'], $collector->rows()[1]['subject'], $collector->rows()[1]['tenant']]);
        self::assertStringNotContainsString('commitment', serialize($collector));
        self::assertSame([1, 2], $inner->sequences);

        $collector->reset();
        self::assertSame([[], 0], [$collector->rows(), $collector->count()]);
        $collector->lateCollect();
        self::assertSame([[], 0], [$collector->rows(), $collector->count()]);
    }

    public function testAFewRowsAreKeptAndEveryOneCounted(): void
    {
        $collector = new AuditDataCollector();
        $trail = new AuditTrail(new InMemoryAuditRows(), new JsonSerializer(), new MockClock(), notifier: $collector);

        for ($i = 0; $i <= AuditDataCollector::MAX_ROWS; ++$i) {
            $trail->record('orders', []);
        }

        $collector->lateCollect();
        self::assertSame(AuditDataCollector::MAX_ROWS + 1, $collector->count());
        self::assertCount(AuditDataCollector::MAX_ROWS, $collector->rows());
        self::assertSame(AuditDataCollector::MAX_ROWS, $collector->rows()[AuditDataCollector::MAX_ROWS - 1]['sequence']);
    }
}
