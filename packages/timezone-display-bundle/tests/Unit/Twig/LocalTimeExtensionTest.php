<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Twig;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TimezoneDisplay\Attendance;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use Phil\TimezoneDisplayBundle\Application\Exception\InvalidTimeArgument;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\LocalTimeExtension;
use Phil\TimezoneDisplayBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(LocalTimeExtension::class)]
#[CoversClass(InvalidTimeArgument::class)]
final class LocalTimeExtensionTest extends TestCase
{
    private const string TARGET = 'data-phil--timezone-display--local-time-target';

    private DateTimeImmutable $instant;

    protected function setUp(): void
    {
        $this->instant = new DateTimeImmutable('2026-12-12T00:00:00Z');
    }

    public function testTheZoneIsTheAccountsThenTheEventsThenTheSites(): void
    {
        $site = new Site();

        self::assertSame('America/Toronto', $site->times->timeZone());
        self::assertSame('Europe/Paris', $site->times->timeZone('Europe/Paris'));
        self::assertSame('Asia/Tokyo', $site->times->timeZone(new DateTimeZone('Asia/Tokyo')));

        $site->store->save('ada', new DateTimeZone('Asia/Kolkata'));
        $site->zones->reset();

        self::assertSame('Asia/Kolkata', $site->times->timeZone('Europe/Paris'));
    }

    public function testALocalTimeIsWrittenInTheVisitorsZoneForTheRequestsLocale(): void
    {
        $site = new Site('fr_CA');
        $time = $this->crawl($site->times->localTime($site->twig, $this->instant))->filter('time');

        self::assertSame('2026-12-12T00:00:00Z', $time->attr('datetime'));
        self::assertSame(LocalTimeFormatter::CONTROLLER, $time->attr('data-controller'));
        self::assertSame('America/Toronto', $time->attr('data-phil--timezone-display--local-time-zone-value'));
        self::assertSame('online', $time->attr('data-phil--timezone-display--local-time-attendance-value'));
        self::assertSame('fr-CA', $time->attr('data-phil--timezone-display--local-time-locale-value'));
        self::assertSame('11 déc. 2026, 19 h 00', $time->filter('['.self::TARGET.'="text"]')->text());
        self::assertSame('HNE', $time->filter('['.self::TARGET.'="abbreviation"]')->text());
        self::assertCount(0, $time->filter('['.self::TARGET.'="visitor"]'));
    }

    public function testWithoutARequestTheDefaultLocaleIsUsed(): void
    {
        $site = new Site();
        $extension = new LocalTimeExtension($site->zones, new LocalTimeFormatter(), new RequestStack(), 'fr');

        self::assertSame('fr', $extension->displayedTime($this->instant)->attributes['data-phil--timezone-display--local-time-locale-value']);
    }

    public function testAnInPersonEventShowsTheVenueThenTheVisitorWhenTheirOffsetDiffers(): void
    {
        $site = new Site();
        $site->store->save('ada', new DateTimeZone('Europe/Paris'));

        $time = $this->crawl($site->times->eventTime($site->twig, $this->instant, 'America/Toronto'))->filter('time');

        self::assertSame('America/Toronto', $time->attr('data-phil--timezone-display--local-time-zone-value'));
        self::assertSame('in-person', $time->attr('data-phil--timezone-display--local-time-attendance-value'));
        self::assertSame("Dec 11, 2026, 7:00\u{202f}PM", $time->filter('['.self::TARGET.'="text"]')->text());
        self::assertStringContainsString('EST in Toronto,', $time->text());
        $visitor = $time->filter('['.self::TARGET.'="visitor"]');
        self::assertNull($visitor->attr('hidden'));
        self::assertSame("Dec 12, 2026, 1:00\u{202f}AM", $visitor->filter('['.self::TARGET.'="visitorText"]')->text());
        self::assertSame('GMT+1', $visitor->filter('['.self::TARGET.'="visitorAbbreviation"]')->text());
        self::assertStringEndsWith('for you', $visitor->text());
    }

    public function testTheVisitorsPartWaitsHiddenForTheBrowserWhenTheServerKnowsNoOtherZone(): void
    {
        $site = new Site('fr');
        $time = $this->crawl($site->times->eventTime($site->twig, $this->instant, new DateTimeZone('America/Toronto'), Attendance::InPerson))->filter('time');
        $visitor = $time->filter('['.self::TARGET.'="visitor"]');

        self::assertNotNull($visitor->attr('hidden'));
        self::assertSame('', $visitor->filter('['.self::TARGET.'="visitorText"]')->text());
        self::assertStringContainsString('à Toronto', $time->text());
        self::assertStringEndsWith('chez vous', $visitor->text());
    }

    public function testAVenueWithoutACityNamesNone(): void
    {
        $site = new Site();
        $time = $this->crawl($site->times->eventTime($site->twig, $this->instant, 'UTC'))->filter('time');

        self::assertStringNotContainsString(' in ', $time->text());
        self::assertCount(1, $time->filter('['.self::TARGET.'="visitor"]'));
    }

    public function testAnOnlineEventIsShownInTheVisitorsZoneAlone(): void
    {
        $site = new Site();
        $site->store->save('ada', new DateTimeZone('Europe/Paris'));

        $time = $this->crawl($site->times->eventTime($site->twig, $this->instant, 'America/Toronto', 'online'))->filter('time');

        self::assertSame('Europe/Paris', $time->attr('data-phil--timezone-display--local-time-zone-value'));
        self::assertSame("Dec 12, 2026, 1:00\u{202f}AM", $time->filter('['.self::TARGET.'="text"]')->text());
        self::assertCount(0, $time->filter('['.self::TARGET.'="visitor"]'));
    }

    public function testTheDisplayedTimeGivesThePartsForATemplateOfTheApplication(): void
    {
        $site = new Site();

        self::assertNull($site->times->displayedTime($this->instant, 'Europe/Paris', 'in-person')->visitor);

        $site->store->save('ada', new DateTimeZone('America/Toronto'));
        $site->zones->reset();

        $time = $site->times->displayedTime($this->instant, 'Europe/Paris', 'in-person');

        self::assertSame('Europe/Paris', $time->shown->zone);
        self::assertSame('America/Toronto', $time->visitor?->zone);
        self::assertSame('America/Toronto', $site->times->displayedTime($this->instant)->shown->zone);
    }

    public function testAZoneThatIsNotAnIanaNameIsAMistakeOfTheTemplate(): void
    {
        $this->expectException(InvalidTimeArgument::class);
        $this->expectExceptionMessageIs('"+05:00" is not an IANA time zone name, such as America/Toronto, written as the tz database writes it.');

        new Site()->times->timeZone('+05:00');
    }

    public function testAnUnknownAttendanceIsAMistakeOfTheTemplate(): void
    {
        $this->expectException(InvalidTimeArgument::class);
        $this->expectExceptionMessageIs('"hybrid" is not an attendance; use "in-person" or "online".');

        $site = new Site();
        $site->times->eventTime($site->twig, $this->instant, 'UTC', 'hybrid');
    }

    public function testTheValuesAreEscaped(): void
    {
        $site = new Site('en');
        $html = $site->times->localTime($site->twig, $this->instant);

        self::assertStringNotContainsString('<script', $html);
        self::assertMatchesRegularExpression('#^<time datetime="2026-12-12T00:00:00Z" data-controller="#', $html);
    }

    private function crawl(string $html): Crawler
    {
        return new Crawler('<!DOCTYPE html><html><body>'.$html.'</body></html>');
    }
}
