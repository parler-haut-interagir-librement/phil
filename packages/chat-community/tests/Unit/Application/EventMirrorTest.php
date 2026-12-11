<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ChatCommunity\Application\EventMirror;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Infrastructure\InMemory\InMemoryMirroredEvents;
use Phil\ChatCommunity\Tests\Unit\Support\FakeChatService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EventMirror::class)]
#[CoversClass(InMemoryMirroredEvents::class)]
final class EventMirrorTest extends TestCase
{
    public function testAnEventIsCreatedOnceThenUpdated(): void
    {
        $service = new FakeChatService();
        $mirror = new EventMirror($service, new InMemoryMirroredEvents());

        self::assertSame('remote-42', $mirror->mirror($this->event()));
        self::assertSame('remote-42', $mirror->mirror($this->event()));
        self::assertSame([['create', '42'], ['update', 'remote-42', '42']], $service->calls);
    }

    public function testACancellationIsExplicitAndAFreshScheduleIsMirroredAnew(): void
    {
        $service = new FakeChatService();
        $mirror = new EventMirror($service, new InMemoryMirroredEvents());
        $mirror->mirror($this->event());

        self::assertNull($mirror->mirror($this->event(cancelled: true), 'Venue closed'));
        self::assertNull($mirror->interestedCount('42'));
        self::assertSame('remote-42', $mirror->mirror($this->event()));
        self::assertSame([['create', '42'], ['cancel', 'remote-42', 'Venue closed'], ['create', '42']], $service->calls);
    }

    public function testACancelledEventNeverMirroredSendsNothing(): void
    {
        $service = new FakeChatService();

        self::assertNull(new EventMirror($service, new InMemoryMirroredEvents())->mirror($this->event(cancelled: true)));
        self::assertSame([], $service->calls);
    }

    public function testTheDefaultReasonOfACancellation(): void
    {
        $service = new FakeChatService();
        $mirror = new EventMirror($service, new InMemoryMirroredEvents());
        $mirror->mirror($this->event());
        $mirror->mirror($this->event(cancelled: true));

        self::assertSame(['cancel', 'remote-42', 'Cancelled on the site'], $service->calls[1]);
    }

    public function testTheInterestedCountIsReadFromTheMirroredEvent(): void
    {
        $service = new FakeChatService();
        $service->interested = 12;

        $mirror = new EventMirror($service, new InMemoryMirroredEvents());

        self::assertNull($mirror->interestedCount('42'));
        $mirror->mirror($this->event());
        self::assertSame(12, $mirror->interestedCount('42'));
        self::assertSame(['interestedCount', 'remote-42'], $service->calls[1]);
    }

    private function event(bool $cancelled = false): CommunityEvent
    {
        return new CommunityEvent('42', 'Game night', 'Library', new DateTimeImmutable('2026-12-12 19:00'), new DateTimeImmutable('2026-12-12 22:00'), cancelled: $cancelled);
    }
}
