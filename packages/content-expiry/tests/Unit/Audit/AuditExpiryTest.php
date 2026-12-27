<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Audit;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\ContentExpiry\Audit\AuditExpiry;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ContentVerified;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Event\ExpiryPlanned;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Tests\Functional\App\JsonSerializer;
use Phil\ContentExpiry\Tests\Unit\Fixture\Trail;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AuditExpiry::class)]
final class AuditExpiryTest extends TestCase
{
    public function testEachFactIsWrittenToTheTrail(): void
    {
        $rows = new Trail();
        $audit = new AuditExpiry(new AuditTrail($rows, new JsonSerializer(), new MockClock()));
        $page = World::page('fr_CA');

        $audit->onExpired(new ContentExpired($page, 'move', 'archives'));
        $audit->onVerified(new ContentVerified($page, 'ada', 3));
        $audit->onPlanned(new ExpiryPlanned($page, 'ada', World::at('2027-04-01'), World::at('2027-05-01'), 'mark'));
        $audit->onPlanned(new ExpiryPlanned($page, 'ada', null, null, null));
        $audit->onClosed(new ExpiryClosed($page, ClosureReason::ContentDeleted));

        self::assertSame([
            ['content', 'content.expired', null, 'content', 'page:1', '{"action":"move","locale":"fr_CA","target":"archives"}'],
            ['content', 'content.verified', 'ada', 'content', 'page:1', '{"locale":"fr_CA","version":3}'],
            ['content', 'content.expiry.planned', 'ada', 'content', 'page:1', '{"action":"mark","expires_at":"2027-05-01T00:00:00+00:00","locale":"fr_CA","visible_from":"2027-04-01T00:00:00+00:00"}'],
            ['content', 'content.expiry.planned', 'ada', 'content', 'page:1', '{"action":null,"expires_at":null,"locale":"fr_CA","visible_from":null}'],
            ['content', 'content.expiry.closed', null, 'content', 'page:1', '{"locale":"fr_CA","reason":"content_deleted"}'],
        ], array_map(static fn (AuditRow $row): array => [$row->segment, $row->facts->action, $row->facts->actor, $row->facts->subject?->type, $row->facts->subject?->id, $row->payload], $rows->rows));
    }

    public function testTheApplicationNamesItsSegment(): void
    {
        $rows = new Trail();
        new AuditExpiry(new AuditTrail($rows, new JsonSerializer(), new MockClock()), 'pages')->onVerified(new ContentVerified(World::page(), 'ada', 1));

        self::assertSame('pages', $rows->rows[0]->segment);
    }
}
