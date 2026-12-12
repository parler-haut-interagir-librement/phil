<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use DateTimeImmutable;
use Phil\LandingPages\InMemoryLandingPageStore;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\LandingPageResolver;
use Phil\LandingPages\Resolution;
use Phil\LandingPages\Schedule;
use Phil\LandingPages\Section\Hero;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(LandingPageResolver::class)]
#[CoversClass(Resolution::class)]
final class LandingPageResolverTest extends TestCase
{
    private InMemoryLandingPageStore $store;

    private MockClock $clock;

    protected function setUp(): void
    {
        $schedule = new Schedule(new DateTimeImmutable('2027-01-01T00:00:00+00:00'), new DateTimeImmutable('2027-02-01T00:00:00+00:00'));
        $this->store = new InMemoryLandingPageStore(
            new LandingPage('gone', 'Gone', [new Hero('Gone')], schedule: $schedule),
            new LandingPage('moved', 'Moved', [new Hero('Moved')], schedule: $schedule, afterExpiry: '/festival'),
        );
        $this->clock = new MockClock(new DateTimeImmutable('2027-01-15T00:00:00+00:00'));
    }

    public function testALivePageIsShown(): void
    {
        $resolution = $this->resolver()->resolve('gone');

        self::assertSame(200, $resolution->status);
        self::assertSame($this->store->find('gone'), $resolution->page);
        self::assertNull($resolution->location);
    }

    public function testAnUnknownPageIsNotFound(): void
    {
        $resolution = $this->resolver()->resolve('unknown', preview: true);

        self::assertSame(404, $resolution->status);
        self::assertNull($resolution->page);
        self::assertNull($resolution->location);
    }

    public function testAPageToComeIsNotFound(): void
    {
        $this->clock->modify('2026-12-31T23:59:59+00:00');

        self::assertSame(404, $this->resolver()->resolve('moved')->status);
        self::assertNull($this->resolver()->resolve('moved')->page);
    }

    public function testAnExpiredPageIsGone(): void
    {
        $this->clock->modify('2027-02-01T00:00:00+00:00');
        $resolution = $this->resolver()->resolve('gone');

        self::assertSame(410, $resolution->status);
        self::assertNull($resolution->page);
        self::assertNull($resolution->location);
    }

    public function testAnExpiredPageSendsItsVisitorsOn(): void
    {
        $this->clock->modify('2027-02-01T00:00:00+00:00');
        $resolution = $this->resolver()->resolve('moved');

        self::assertSame(302, $resolution->status);
        self::assertNull($resolution->page);
        self::assertSame('/festival', $resolution->location);
    }

    public function testAPreviewShowsAPageOutsideItsSchedule(): void
    {
        $this->clock->modify('2027-02-01T00:00:00+00:00');

        self::assertSame(200, $this->resolver()->resolve('moved', preview: true)->status);
        self::assertSame($this->store->find('moved'), $this->resolver()->resolve('moved', true)->page);
    }

    private function resolver(): LandingPageResolver
    {
        return new LandingPageResolver($this->store, $this->clock);
    }
}
