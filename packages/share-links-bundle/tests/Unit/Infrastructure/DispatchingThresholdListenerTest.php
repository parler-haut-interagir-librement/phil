<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\VisitCount;
use Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached;
use Phil\ShareLinksBundle\Infrastructure\EventDispatcher\DispatchingThresholdListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(DispatchingThresholdListener::class)]
#[CoversClass(ShareLinkThresholdReached::class)]
final class DispatchingThresholdListenerTest extends TestCase
{
    public function testTheAlertIsDispatchedAsAnEvent(): void
    {
        $events = new EventDispatcher();
        $heard = [];
        $events->addListener(ShareLinkThresholdReached::class, static function (ShareLinkThresholdReached $event) use (&$heard): void {
            $heard[] = $event;
        });
        $link = new ShareLink('l-1', 'Beta testers', new SharedResource('document', '42'), false, 'h', 'owner', new DateTimeImmutable('2026-12-16'), null);
        $visits = new VisitCount(10, 4);

        new DispatchingThresholdListener($events)->thresholdReached($link, $visits);

        self::assertCount(1, $heard);
        self::assertSame($link, $heard[0]->link);
        self::assertSame($visits, $heard[0]->visits);
    }
}
