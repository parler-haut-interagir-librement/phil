<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AuditBundle\Application\Anchoring;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\DashboardFeed;
use Phil\AuditBundle\Application\Purging;
use Phil\AuditBundle\Application\TrailVerification;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Chain\SiteSegment;
use Phil\AuditBundle\Infrastructure\Anchor\JsonLinesAnchorStore;
use Phil\AuditBundle\Infrastructure\Console\AnchorCommand;
use Phil\AuditBundle\Infrastructure\Console\FeedCommand;
use Phil\AuditBundle\Infrastructure\Console\PurgeCommand;
use Phil\AuditBundle\Infrastructure\Console\VerifyCommand;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAnchors;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAuditRows;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryCheckpoints;
use Phil\AuditBundle\Tests\Unit\Fixture\JsonSerializer;
use Phil\AuditBundle\Tests\Unit\Fixture\RecordingExporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(AnchorCommand::class)]
#[CoversClass(VerifyCommand::class)]
#[CoversClass(FeedCommand::class)]
#[CoversClass(PurgeCommand::class)]
final class CommandsTest extends TestCase
{
    public function testTheTrailIsAnchoredThenVerifiedAndARewriteFailsLoudly(): void
    {
        $rows = new InMemoryAuditRows();
        $trail = new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'));
        $first = $trail->record('orders', ['order' => 1]);
        $head = $trail->record('orders', ['order' => 2]);
        $trail->record('members', ['member' => 'm-1']);
        $store = new JsonLinesAnchorStore(sys_get_temp_dir().'/phil-audit-'.bin2hex(random_bytes(4)).'.jsonl');

        $anchor = new AnchorCommand(new Anchoring($rows, $store), new MockClock('2026-11-04 23:59 UTC'));
        self::assertSame('phil:audit:anchor', $anchor->getName());
        $anchored = new CommandTester($anchor);
        self::assertSame(Command::SUCCESS, $anchored->execute([]));
        self::assertSame("members: {$rows->rows['members'][1]->hash}\norders: {$head->hash}\n2 segment(s) anchored.\n", $anchored->getDisplay());
        self::assertSame('2026-11-04T23:59:00+00:00', $store->anchors('orders')[0]->periodEnd->format('c'));

        $verify = new VerifyCommand(new TrailVerification($rows, $store));
        self::assertSame('phil:audit:verify', $verify->getName());
        $holds = new CommandTester($verify);
        self::assertSame(Command::SUCCESS, $holds->execute([]));
        self::assertSame("members: holds\norders: holds\n", $holds->getDisplay());

        $rows->rows['orders'][2] = AuditRow::append($first, 'orders', RowKind::Event, new DateTimeImmutable('2026-11-04 12:00 UTC'), 'test-1', '{"order":3}');
        $broken = new CommandTester($verify);
        self::assertSame(Command::FAILURE, $broken->execute([]));
        self::assertSame("members: holds\norders: no row has the head hash anchored at 2026-11-04T23:59:00+00:00\norders: BROKEN\n1 break(s): the audit trail does not hold.\n", $broken->getDisplay());

        $memberBroken = new InMemoryAuditRows();
        $memberBroken->rows['members'][1] = AuditRow::restore('members', 1, RowKind::Event, new DateTimeImmutable(), 'v', '{}', AuditRow::GENESIS, str_repeat('f', 64));
        $memberBroken->rows['orders'] = $rows->rows['orders'];
        unset($memberBroken->rows['orders'][2]);
        $first2 = new CommandTester(new VerifyCommand(new TrailVerification($memberBroken)));
        self::assertSame(Command::FAILURE, $first2->execute([]));
        self::assertStringEndsWith("members: BROKEN\norders: holds\n1 break(s): the audit trail does not hold.\n", $first2->getDisplay());

        $one = new CommandTester($verify);
        self::assertSame(Command::SUCCESS, $one->execute(['segments' => ['members']]));
        self::assertSame("members: holds\n", $one->getDisplay());

        $empty = new CommandTester(new AnchorCommand(new Anchoring(new InMemoryAuditRows(), $store), new NativeClock()));
        self::assertSame(Command::SUCCESS, $empty->execute([]));
        self::assertSame("0 segment(s) anchored.\n", $empty->getDisplay());
    }

    public function testTheVerificationAsJsonNamesNoFact(): void
    {
        $rows = new InMemoryAuditRows();
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record('members', ['email' => 'ada@example.com']);
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record('orders', ['order' => 1]);
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record('orders', ['order' => 2]);
        $store = new JsonLinesAnchorStore(sys_get_temp_dir().'/phil-audit-'.bin2hex(random_bytes(4)).'.jsonl');
        new Anchoring($rows, $store)->anchor(new DateTimeImmutable('2026-11-04 23:59 UTC'));
        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows, $store)));

        self::assertSame(Command::SUCCESS, $verify->execute(['--format' => 'json']));
        self::assertSame(['segments' => [['segment' => 'members', 'state' => 'holds', 'breaks' => []], ['segment' => 'orders', 'state' => 'holds', 'breaks' => []]], 'broken' => 0, 'explained' => 0, 'holds' => true], json_decode($verify->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));

        unset($rows->rows['orders'][2]);
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-05 00:10 UTC'))->recordDiscontinuity('orders', 'restored from the backup of 2026-11-04');
        $rows->rows['members'][1] = AuditRow::restore('members', 1, RowKind::Event, new DateTimeImmutable('2026-11-04 12:00 UTC'), 'test-1', '{"email":"ada@example.com"}', AuditRow::GENESIS, str_repeat('f', 64));
        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows, $store)));

        self::assertSame(Command::FAILURE, $verify->execute(['--format' => 'json', 'segments' => ['orders']]));
        self::assertSame([
            'segments' => [['segment' => 'orders', 'state' => 'broken', 'breaks' => [
                ['sequence' => null, 'reason' => 'no row has the head hash anchored at 2026-11-04T23:59:00+00:00', 'explained' => false],
                ['sequence' => 2, 'reason' => 'the discontinuity is covered by no anchor', 'explained' => false],
            ]]],
            'broken' => 2,
            'explained' => 0,
            'holds' => false,
        ], json_decode($verify->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));

        self::assertSame(Command::FAILURE, $verify->execute(['--format' => 'json']));
        self::assertStringContainsString('"state": "broken"', $verify->getDisplay());
        self::assertStringContainsString("\n    \"broken\": 4,\n", $verify->getDisplay(), 'The alarms of every segment add up.');
        self::assertStringNotContainsString('ada@example.com', $verify->getDisplay());

        new Anchoring($rows, $store)->anchor(new DateTimeImmutable('2026-11-05 00:15 UTC'));
        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows, $store)));

        self::assertSame(Command::FAILURE, $verify->execute(['--format' => 'json', 'segments' => ['orders']]));
        $report = json_decode($verify->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertSame([['segment' => 'orders', 'state' => 'explained', 'breaks' => [['sequence' => 2, 'reason' => 'no row has the head hash anchored at 2026-11-04T23:59:00+00:00: explained by this discontinuity', 'explained' => true]]]], $report['segments']);
        self::assertSame([0, 1, false], [$report['broken'], $report['explained'], $report['holds']]);
        self::assertSame(Command::SUCCESS, $verify->execute(['--format' => 'json', 'segments' => ['orders'], '--accept-explained' => true]));
        self::assertStringContainsString('"holds": true', $verify->getDisplay());
        $verify->execute(['--format' => 'json', 'segments' => ['orders', 'members']]);
        self::assertStringContainsString("\n    \"explained\": 1,\n", $verify->getDisplay(), 'The explained breaks of every segment add up.');
    }

    public function testAnchorsThatCannotBeReadFailTheVerificationAndThePurge(): void
    {
        $rows = new InMemoryAuditRows();
        $clock = new MockClock('2026-11-04 12:00 UTC');
        $trail = new AuditTrail($rows, new JsonSerializer(), $clock);
        $trail->record('orders', ['order' => 1]);

        $file = sys_get_temp_dir().'/phil-audit-'.bin2hex(random_bytes(4)).'.jsonl';
        file_put_contents($file, 'damaged');
        $store = new JsonLinesAnchorStore($file);
        $reason = \sprintf('Line 1 of %s is not an anchor: the file was damaged or changed.', $file);
        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows, $store)));

        self::assertSame(Command::FAILURE, $verify->execute([]));
        self::assertSame($reason." No segment was verified.\n", $verify->getDisplay());
        self::assertSame(Command::FAILURE, $verify->execute(['--format' => 'json']));
        self::assertSame(['segments' => [], 'broken' => 0, 'explained' => 0, 'holds' => false, 'error' => $reason], json_decode($verify->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringContainsString("\n    \"holds\": false,\n", $verify->getDisplay());

        $clock->modify('+8 years');
        $purge = new CommandTester(new PurgeCommand(new Purging($rows, $rows, $store, $trail, $clock, 'audit.purges'), $clock, 'P7Y'));

        self::assertSame(Command::FAILURE, $purge->execute([]));
        self::assertSame($reason." Nothing more was purged.\n", $purge->getDisplay());
        self::assertCount(1, $rows->rows['orders']);
    }

    public function testAnAnchoredRestoreHoldsButIsSaid(): void
    {
        $rows = new InMemoryAuditRows();
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record('orders', ['order' => 1]);
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record('orders', ['order' => 2]);
        $store = new JsonLinesAnchorStore(sys_get_temp_dir().'/phil-audit-'.bin2hex(random_bytes(4)).'.jsonl');
        new Anchoring($rows, $store)->anchor(new DateTimeImmutable('2026-11-04 23:59 UTC'));

        unset($rows->rows['orders'][2]);
        new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-05 00:10 UTC'))->recordDiscontinuity('orders', 'restored from the backup of 2026-11-04');
        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows, $store)));

        self::assertSame(Command::FAILURE, $verify->execute([]));
        self::assertSame("orders: no row has the head hash anchored at 2026-11-04T23:59:00+00:00\norders #2: the discontinuity is covered by no anchor\norders: BROKEN\n2 break(s): the audit trail does not hold.\n", $verify->getDisplay());

        new Anchoring($rows, $store)->anchor(new DateTimeImmutable('2026-11-05 00:15 UTC'));

        self::assertSame(Command::FAILURE, $verify->execute([]), 'An explained break fails until it was reviewed.');
        self::assertSame("orders #2: no row has the head hash anchored at 2026-11-04T23:59:00+00:00: explained by this discontinuity\norders: holds, with 1 explained break(s) to review\n1 explained break(s) to review: run again with --accept-explained once they were.\n", $verify->getDisplay());
        self::assertSame(Command::SUCCESS, $verify->execute(['--accept-explained' => true]));
        self::assertSame("orders #2: no row has the head hash anchored at 2026-11-04T23:59:00+00:00: explained by this discontinuity\norders: holds, with 1 explained break(s) to review\n", $verify->getDisplay());

        $head = $rows->head('orders');
        self::assertInstanceOf(AuditRow::class, $head);
        $rows->rows['orders'][3] = AuditRow::restore('orders', 3, RowKind::Event, new DateTimeImmutable('2026-11-05 00:20 UTC'), 'test-1', '{}', $head->hash, str_repeat('a', 64));

        self::assertSame(Command::FAILURE, $verify->execute(['--accept-explained' => true]));
        self::assertSame("orders #3: the row was changed after it was written\norders #2: no row has the head hash anchored at 2026-11-04T23:59:00+00:00: explained by this discontinuity\norders: BROKEN\n1 break(s): the audit trail does not hold.\n", $verify->getDisplay(), 'An explained break does not make up for an alarm.');
    }

    public function testTheExplainedBreaksOfEverySegmentAreCounted(): void
    {
        $rows = new InMemoryAuditRows();
        $store = new JsonLinesAnchorStore(sys_get_temp_dir().'/phil-audit-'.bin2hex(random_bytes(4)).'.jsonl');
        $segments = ['members', 'orders'];

        foreach ($segments as $segment) {
            new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record($segment, ['n' => 1]);
            new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-04 12:00 UTC'))->record($segment, ['n' => 2]);
        }

        new Anchoring($rows, $store)->anchor(new DateTimeImmutable('2026-11-04 23:59 UTC'));

        foreach ($segments as $segment) {
            unset($rows->rows[$segment][2]);
            new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-05 00:10 UTC'))->recordDiscontinuity($segment, 'restored');
        }

        new Anchoring($rows, $store)->anchor(new DateTimeImmutable('2026-11-05 00:15 UTC'));
        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows, $store)));

        self::assertSame(Command::FAILURE, $verify->execute([]));
        self::assertStringEndsWith("2 explained break(s) to review: run again with --accept-explained once they were.\n", $verify->getDisplay());
    }

    public function testOneSiteIsVerifiedOnItsOwn(): void
    {
        $rows = new InMemoryAuditRows();
        $trail = new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-12 09:00 UTC'), siteSegments: true);
        $trail->record('orders', [], Facts::of('order.created', null, null, 'acme'));
        $trail->record('orders', [], Facts::of('order.created', null, null, 'globex'));

        $verify = new CommandTester(new VerifyCommand(new TrailVerification($rows)));

        self::assertSame(Command::SUCCESS, $verify->execute(['--tenant' => 'acme']));
        self::assertSame(SiteSegment::of('orders', 'acme').": holds\n", $verify->getDisplay());

        self::assertSame(Command::SUCCESS, $verify->execute(['--tenant' => 'initech']));
        self::assertSame("No segment to verify.\n", $verify->getDisplay());

        self::assertSame(Command::SUCCESS, $verify->execute([]));
        self::assertSame(2, substr_count($verify->getDisplay(), ': holds'));
    }

    public function testTheFeedIsRunBounded(): void
    {
        $rows = new InMemoryAuditRows();
        $trail = new AuditTrail($rows, new JsonSerializer(), new MockClock('2026-11-12 09:00 UTC'));

        foreach (range(1, 3) as $order) {
            $trail->record('orders', ['order' => $order]);
        }

        $trail->record('members', ['member' => 1]);
        $exporter = new RecordingExporter();
        $command = new FeedCommand(new DashboardFeed($rows, $exporter, new InMemoryCheckpoints()));
        $feed = new CommandTester($command);

        self::assertSame('phil:audit:feed', $command->getName());
        self::assertSame(Command::SUCCESS, $feed->execute(['segments' => ['orders'], '--max' => '2']));
        self::assertSame("orders: 2\n2 fact(s) sent.\n", $feed->getDisplay());
        self::assertSame(Command::SUCCESS, $feed->execute([]));
        self::assertSame("members: 1\norders: 1\n2 fact(s) sent.\n", $feed->getDisplay());
        self::assertSame(Command::SUCCESS, $feed->execute([]));
        self::assertSame("0 fact(s) sent.\n", $feed->getDisplay());
        self::assertSame('100000', $command->getDefinition()->getOption('max')->getDefault());

        foreach (['0', '-1', 'ten', '1000000000', '01', "5\n"] as $max) {
            self::assertSame(Command::INVALID, $feed->execute(['--max' => $max]), $max);
            self::assertSame("--max is a whole number of rows, from 1 to 999999999.\n", $feed->getDisplay());
        }

        self::assertCount(3, $exporter->batches, 'Orders 1 and 2, then member 1, then order 3.');
    }

    public function testTheSegmentsOlderThanTheRetentionArePurged(): void
    {
        $rows = new InMemoryAuditRows();
        $anchors = new InMemoryAnchors();
        $clock = new MockClock('2019-03-01 10:00 UTC');
        $trail = new AuditTrail($rows, new JsonSerializer(), $clock);
        $trail->record('orders', ['order' => 1]);
        $trail->record('orders', ['order' => 2]);
        $trail->record('members', ['member' => 'm-1']);
        new Anchoring($rows, $anchors)->anchor(new DateTimeImmutable('2019-03-01 23:59 UTC'));
        $trail->record('members', ['member' => 'm-2']);
        $trail->record('zeta', ['z' => 1]);

        $clock->modify('2026-12-12 09:00 UTC');
        $purge = new PurgeCommand(new Purging($rows, $rows, $anchors, $trail, $clock, 'audit.purges'), $clock, 'P7Y');
        self::assertSame('phil:audit:purge', $purge->getName());

        $dry = new CommandTester($purge);
        self::assertSame(Command::FAILURE, $dry->execute(['--dry-run' => true]));
        self::assertSame("members: kept, no anchor holds its first row and its head\norders: rows 1 to 2 would be purged\nzeta: kept, no anchor holds its first row and its head\n2 segment(s) kept: run phil:audit:anchor, then purge again.\n", $dry->getDisplay());
        self::assertSame([], $rows->purged);

        $young = new CommandTester($purge);
        self::assertSame(Command::SUCCESS, $young->execute(['--older-than' => 'P8Y']));
        self::assertSame('', $young->getDisplay(), 'Nothing is older than eight years.');

        $purged = new CommandTester($purge);
        self::assertSame(Command::FAILURE, $purged->execute([]));
        self::assertSame("members: kept, no anchor holds its first row and its head\norders: rows 1 to 2 purged\nzeta: kept, no anchor holds its first row and its head\n2 segment(s) kept: run phil:audit:anchor, then purge again.\n", $purged->getDisplay());
        self::assertSame([['orders', 2]], $rows->purged);

        new Anchoring($rows, $anchors)->anchor(new DateTimeImmutable('2026-12-12 09:00 UTC'));
        $done = new CommandTester($purge);
        self::assertSame(Command::SUCCESS, $done->execute([]));
        self::assertSame("members: rows 1 to 2 purged\nzeta: rows 1 to 1 purged\n", $done->getDisplay());

        $unset = new CommandTester(new PurgeCommand(new Purging($rows, $rows, $anchors, $trail, $clock, 'audit.purges'), $clock, null));
        self::assertSame(Command::INVALID, $unset->execute([]));
        self::assertSame("No retention: set phil_audit.purge.older_than or pass --older-than.\n", $unset->getDisplay());
        self::assertSame(Command::INVALID, $unset->execute(['--older-than' => 'PT0S']));
        self::assertSame("A retention is an ISO 8601 duration above zero, such as P7Y; \"PT0S\" is not.\n", $unset->getDisplay());
        self::assertSame(Command::SUCCESS, $unset->execute(['--older-than' => 'P1D']));
    }
}
