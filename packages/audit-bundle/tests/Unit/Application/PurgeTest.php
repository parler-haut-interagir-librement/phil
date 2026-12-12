<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Application\Anchoring;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Purging;
use Phil\AuditBundle\Application\TrailVerification;
use Phil\AuditBundle\Domain\Chain\Anchor;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\ChainBreak;
use Phil\AuditBundle\Domain\Chain\ChainVerifier;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Contract\AnchorReader;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAnchors;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAuditRows;
use Phil\AuditBundle\Tests\Unit\Fixture\JsonSerializer;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Purging::class)]
#[CoversClass(Purge::class)]
#[CoversClass(ChainVerifier::class)]
#[CoversClass(TrailVerification::class)]
#[CoversClass(AuditTrail::class)]
final class PurgeTest extends TestCase
{
    private const string SERVICE = 'audit.purges';

    private InMemoryAuditRows $rows;

    private InMemoryAnchors $anchors;

    private MockClock $clock;

    private AuditTrail $trail;

    #[Override]
    protected function setUp(): void
    {
        $this->rows = new InMemoryAuditRows();
        $this->anchors = new InMemoryAnchors();
        $this->clock = new MockClock('2019-03-01 10:00 UTC');
        $this->trail = new AuditTrail($this->rows, new JsonSerializer(), $this->clock);
    }

    public function testAnAnchoredSegmentOlderThanTheRetentionIsPurgedWholeAndTheTrailStillHolds(): void
    {
        $first = $this->trail->record('orders', ['order' => 1]);
        $head = $this->trail->record('orders', ['order' => 2]);
        $this->clock->modify('2026-11-01 10:00 UTC');
        $this->trail->record('members', ['member' => 'm-1']);
        $this->anchor('2026-11-01 23:59 UTC');
        $this->clock->modify('2026-12-12 09:00 UTC');

        $purged = $this->purging()->purge(new DateTimeImmutable('2025-12-12 09:00 UTC'));

        $expected = new Purge('orders', 1, $first->hash, 2, $head->hash, new DateTimeImmutable('2019-03-01 10:00 UTC'), new DateTimeImmutable('2026-12-12 09:00 UTC'));
        self::assertEquals(['orders' => $expected], $purged);
        self::assertSame([['orders', 2]], $this->rows->purged);
        self::assertSame(['audit.purges', 'members'], $this->rows->segments());

        $record = $this->rows->rows[self::SERVICE][1];
        self::assertSame([RowKind::Purge, Purge::VERSION, ['audit.purge', '', 'audit.segment', 'orders', '']], [$record->kind, $record->version, $record->facts->hashLines()]);
        self::assertSame("segment=orders\nfirst_sequence=1\nfirst_hash={$first->hash}\nhead_sequence=2\nhead_hash={$head->hash}\nhead_recorded_at=2019-03-01T10:00:00.000000Z", $record->payload);
        self::assertEquals($expected, Purge::fromRow($record));

        $verification = new TrailVerification($this->rows, $this->anchors, self::SERVICE);
        self::assertSame(['audit.purges' => [], 'members' => []], $verification->verify());
        self::assertSame(['orders' => []], $verification->verify(['orders']), 'The anchors of the rows purged are retired.');
        self::assertEquals(['orders' => [$expected]], $verification->purges());

        $unaware = new TrailVerification($this->rows, $this->anchors)->verify(['orders'])['orders'];
        self::assertSame(['orders: the anchor of 2026-11-01T23:59:00+00:00 does not start where the chain starts'], array_map(static fn (ChainBreak $break): string => $break->toString(), $unaware));
        self::assertSame([], new TrailVerification($this->rows, $this->anchors)->purges());

        // The segment starts again; its new rows are verified on their own, against the anchors written after the purge.
        $again = $this->trail->record('orders', ['order' => 3]);
        self::assertSame([1, AuditRow::GENESIS], [$again->sequence, $again->previousHash]);
        $this->anchor('2026-12-12 23:59 UTC');
        self::assertSame(['orders' => []], $verification->verify(['orders']));
    }

    public function testEverySegmentOldEnoughIsPurgedAndReadBack(): void
    {
        $this->trail->record('members', ['member' => 'm-1']);
        $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2026-12-12 09:00 UTC');

        self::assertSame(['members', 'orders'], array_keys($this->purging()->purge(new DateTimeImmutable('2025-01-01 UTC'))));
        self::assertSame(['members', 'orders'], array_keys(new TrailVerification($this->rows, $this->anchors, self::SERVICE)->purges()));
        self::assertSame([self::SERVICE], $this->rows->segments());
    }

    public function testASegmentEmptiedMeanwhileIsLeftAlone(): void
    {
        $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2026-12-12 09:00 UTC');
        $rows = $this->rows;

        foreach (['head', 'first'] as $emptied) {
            $racing = new readonly class($rows, $emptied) implements AuditRowRepository {
                public function __construct(private InMemoryAuditRows $rows, private string $emptied)
                {
                }

                #[Override]
                public function first(string $segment): ?AuditRow
                {
                    return 'first' === $this->emptied ? null : $this->rows->first($segment);
                }

                #[Override]
                public function head(string $segment): ?AuditRow
                {
                    return 'head' === $this->emptied ? null : $this->rows->head($segment);
                }

                #[Override]
                public function append(AuditRow $row): void
                {
                    $this->rows->append($row);
                }

                #[Override]
                public function rows(string $segment): iterable
                {
                    return $this->rows->rows($segment);
                }

                #[Override]
                public function rowsAfter(string $segment, int $sequence, int $limit): array
                {
                    return $this->rows->rowsAfter($segment, $sequence, $limit);
                }

                #[Override]
                public function segments(): array
                {
                    return $this->rows->segments();
                }
            };

            self::assertSame([], new Purging($racing, $rows, $this->anchors, $this->trail, $this->clock, self::SERVICE)->purge(new DateTimeImmutable('2025-01-01 UTC')), $emptied);
        }

        self::assertSame([], $rows->purged);
    }

    public function testOnlyWhatAnAnchorHoldsIsPurged(): void
    {
        $first = $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->trail->record('orders', ['order' => 2]);
        $this->clock->modify('2026-12-12 09:00 UTC');

        self::assertSame(['orders' => null], $this->purging()->purge(new DateTimeImmutable('2025-01-01 UTC')), 'The head was never anchored.');
        self::assertSame([], $this->rows->purged);
        self::assertArrayNotHasKey(self::SERVICE, $this->rows->rows);

        $head = $this->rows->head('orders');
        self::assertInstanceOf(AuditRow::class, $head);
        $otherStart = new readonly class($head) implements AnchorReader {
            public function __construct(private AuditRow $head)
            {
            }

            #[Override]
            public function anchors(string $segment): array
            {
                return [new Anchor($segment, new DateTimeImmutable('2019-03-02 UTC'), str_repeat('a', 64), $this->head->hash)];
            }
        };
        $purging = new Purging($this->rows, $this->rows, $otherStart, $this->trail, $this->clock, self::SERVICE);
        self::assertSame(['orders' => null], $purging->purge(new DateTimeImmutable('2025-01-01 UTC')), 'The anchor does not start at the first row.');

        $this->anchor('2019-03-02 UTC');
        self::assertSame([], $this->purging()->purge(new DateTimeImmutable('2019-03-01 10:00 UTC')), 'A head recorded at the limit is kept.');
        self::assertSame(1, $first->sequence);
        self::assertSame(['orders'], array_keys($this->purging()->purge(new DateTimeImmutable('2019-03-01 10:00:00.000001 UTC'))));
    }

    public function testADryRunSaysWhatWouldBePurgedAndTouchesNothing(): void
    {
        $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2026-12-12 09:00 UTC');

        $purged = $this->purging()->purge(new DateTimeImmutable('2025-01-01 UTC'), dryRun: true);

        self::assertSame([1, 1, '2026-12-12T09:00:00+00:00'], [$purged['orders']?->firstSequence, $purged['orders']?->headSequence, $purged['orders']?->purgedAt->format('c')]);
        self::assertSame([], $this->rows->purged);
        self::assertSame(['orders'], $this->rows->segments());
    }

    public function testTheServiceSegmentIsNeverPurged(): void
    {
        $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2020-01-01 00:00 UTC');
        $this->purging()->purge(new DateTimeImmutable('2019-06-01 UTC'));
        $this->anchor('2020-01-01 23:59 UTC');
        $this->clock->modify('2026-12-12 00:00 UTC');

        self::assertSame([], $this->purging()->purge(new DateTimeImmutable('2025-01-01 UTC')));
        self::assertSame([self::SERVICE], $this->rows->segments());
    }

    public function testTheChainTakesUpAfterTheRowsPurged(): void
    {
        $first = $this->trail->record('orders', ['order' => 1]);
        $head = $this->trail->record('orders', ['order' => 2]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2019-03-02 00:00 UTC');
        // Appended while the purge ran: the purge removes the rows up to the head it checked, never this one.
        $late = $this->trail->record('orders', ['order' => 3]);
        $this->trail->recordPurge(self::SERVICE, Purge::of($first, $head, $this->clock->now()));
        $this->rows->purge('orders', 2);
        $verification = new TrailVerification($this->rows, $this->anchors, self::SERVICE);

        self::assertSame(['orders' => []], $verification->verify(['orders']));

        $this->rows->rows['orders'] = [4 => AuditRow::restore('orders', 4, RowKind::Event, $late->recordedAt, 'test-1', $late->payload, $late->previousHash, $late->hash)];
        self::assertSame([
            'orders #4: row 1 is missing',
            'orders #4: the row was changed after it was written',
            'orders #4: the row does not link to the row before it',
        ], $this->breaks($verification->verify(['orders'])['orders']), 'A row at another place does not take up after the purge.');
    }

    public function testAPurgeNoAnchorFixedIsAnAlarm(): void
    {
        $first = $this->trail->record('orders', ['order' => 1]);
        $head = $this->trail->record('orders', ['order' => 2]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2019-03-02 00:00 UTC');
        $this->trail->record('orders', ['order' => 3]);
        $unanchored = $this->rows->head('orders');
        self::assertInstanceOf(AuditRow::class, $unanchored);
        $this->trail->recordPurge(self::SERVICE, Purge::of($first, $unanchored, $this->clock->now()));
        $this->rows->purge('orders', 3);

        self::assertSame(
            ['orders: rows 1 to 3 were purged at 2019-03-02T00:00:00+00:00 with a head no anchor has'],
            $this->breaks(new TrailVerification($this->rows, $this->anchors, self::SERVICE)->verify(['orders'])['orders']),
        );
        self::assertSame(2, $head->sequence);
    }

    public function testAnAnchorWrittenAfterThePurgeIsNotRetired(): void
    {
        $first = $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2019-03-02 00:00 UTC');
        $this->purging()->purge(new DateTimeImmutable('2019-03-02 UTC'));
        $this->anchors->write('orders', new DateTimeImmutable('2019-03-02 00:00:01 UTC'), $first->hash, $first->hash);
        $this->anchors->write('orders', new DateTimeImmutable('2019-03-02 UTC'), $first->hash, $first->hash);

        self::assertSame(
            ['orders: the anchor of 2019-03-02T00:00:01+00:00 does not start where the chain starts'],
            $this->breaks(new TrailVerification($this->rows, $this->anchors, self::SERVICE)->verify(['orders'])['orders']),
            'An anchor written at the instant of the purge is retired; one written after it is not.',
        );
    }

    public function testAPurgeRowChangedRetiresNothing(): void
    {
        $this->trail->record('orders', ['order' => 1]);
        $this->anchor('2019-03-01 23:59 UTC');
        $this->clock->modify('2019-03-02 00:00 UTC');
        $this->purging()->purge(new DateTimeImmutable('2019-03-02 UTC'));
        $record = $this->rows->rows[self::SERVICE][1];
        $this->rows->rows[self::SERVICE][1] = AuditRow::restore(self::SERVICE, 1, RowKind::Purge, $record->recordedAt->modify('+1 year'), $record->version, $record->payload, $record->previousHash, $record->hash, $record->facts);
        $verification = new TrailVerification($this->rows, $this->anchors, self::SERVICE);

        self::assertSame([], $verification->purges());
        self::assertSame(['orders: the anchor of 2019-03-01T23:59:00+00:00 does not start where the chain starts'], $this->breaks($verification->verify(['orders'])['orders']));
    }

    public function testOnlyAPurgeRowReadsAsAPurge(): void
    {
        $first = $this->trail->record('orders', ['order' => 1]);
        $purge = Purge::of($first, $first, new DateTimeImmutable('2026-12-12 UTC'));
        $row = static fn (string $payload, RowKind $kind = RowKind::Purge, string $version = Purge::VERSION): AuditRow => AuditRow::append(null, self::SERVICE, $kind, new DateTimeImmutable('2026-12-12 UTC'), $version, $payload);
        $lines = explode("\n", $purge->payload());

        self::assertEquals($purge, Purge::fromRow($row($purge->payload())));
        self::assertNull(Purge::fromRow($row($purge->payload(), RowKind::Event)));
        self::assertNull(Purge::fromRow($row($purge->payload(), version: 'test-1')));

        foreach ([
            implode("\n", \array_slice($lines, 1)),
            $purge->payload()."\nextra=1",
            implode("\n", [$lines[1], $lines[0], ...\array_slice($lines, 2)]),
            str_replace('segment=orders', 'segment=Orders', $purge->payload()),
            str_replace('segment=orders', 'segment=', $purge->payload()),
            str_replace('first_sequence=1', 'first_sequence=0', $purge->payload()),
            str_replace('first_sequence=1', 'first_sequence=01', $purge->payload()),
            str_replace('first_sequence=1', 'first_sequence=2', $purge->payload()),
            str_replace('head_sequence=1', 'head_sequence=1x', $purge->payload()),
            str_replace('first_hash='.$first->hash, 'first_hash='.strtoupper($first->hash), $purge->payload()),
            str_replace('first_hash='.$first->hash, 'first_hash='.$first->hash.'0', $purge->payload()),
            str_replace('head_hash='.$first->hash, 'head_hash=0'.$first->hash, $purge->payload()),
            str_replace('2019-03-01T10:00:00.000000Z', '2019-02-30T10:00:00.000000Z', $purge->payload()),
            str_replace('2019-03-01T10:00:00.000000Z', '2019-03-01T10:00:00Z', $purge->payload()),
            str_replace('2019-03-01T10:00:00.000000Z', 'x2019-03-01T10:00:00.000000Z', $purge->payload()),
            str_replace('segment=orders', 'segment', $purge->payload()),
            str_replace('segment=orders', 'segment=orders!', $purge->payload()),
            str_replace('segment=orders', 'segment=orders=x', $purge->payload()),
            str_replace('first_sequence=1', 'first_sequence=1x', $purge->payload()),
            str_replace('head_sequence=1', 'head_sequence=x1', $purge->payload()),
            str_replace('head_sequence=1', 'head_sequence= 1', $purge->payload()),
            str_replace('2019-03-01T10:00:00.000000Z', "\x002019-03-01T10:00:00.000000Z", $purge->payload()),
            str_replace('2019-03-01T10:00:00.000000Z', "2019-03-01T10:00:00.000000Z\0", $purge->payload()),
            str_replace('2019-03-01T10:00:00.000000Z', "2019-03-01T10:00:00.000000Z\n", $purge->payload()),
        ] as $payload) {
            self::assertNull(Purge::fromRow($row($payload)), $payload);
        }

        self::assertSame(2, Purge::fromRow($row(str_replace('head_sequence=1', 'head_sequence=2', $purge->payload())))?->headSequence);
        self::assertSame('2019-03-01T10:00:00.000000Z', Purge::fromRow($row($purge->payload()))?->headRecordedAt->format(AuditRow::INSTANT));
        $offset = new Purge('orders', 1, $first->hash, 1, $first->hash, new DateTimeImmutable('2019-03-01 11:00 +01:00'), new DateTimeImmutable());
        self::assertSame($purge->payload(), $offset->payload(), 'The instant is written in UTC.');
    }

    public function testARetentionIsADurationAboveZero(): void
    {
        self::assertSame(7, Purge::retention('P7Y')->y);
        self::assertSame(1, Purge::retention('PT1S')->s);

        foreach (['PT0S', 'P0D', '', 'seven years', 'P-1D'] as $duration) {
            try {
                Purge::retention($duration);
                self::fail($duration);
            } catch (InvalidValue $invalidValue) {
                self::assertSame(\sprintf('A retention is an ISO 8601 duration above zero, such as P7Y; "%s" is not.', $duration), $invalidValue->getMessage());
            }
        }
    }

    private function purging(): Purging
    {
        return new Purging($this->rows, $this->rows, $this->anchors, $this->trail, $this->clock, self::SERVICE);
    }

    private function anchor(string $periodEnd): void
    {
        new Anchoring($this->rows, $this->anchors)->anchor(new DateTimeImmutable($periodEnd));
    }

    /**
     * @param list<ChainBreak> $breaks
     *
     * @return list<string>
     */
    private function breaks(array $breaks): array
    {
        return array_map(static fn (ChainBreak $break): string => $break->toString(), $breaks);
    }
}
