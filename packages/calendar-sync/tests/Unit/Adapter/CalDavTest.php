<?php

declare(strict_types=1);

namespace Phil\CalendarSync\Tests\Unit\Adapter;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CalendarSync\Adapter\CalDav;
use Phil\CalendarSync\Adapter\HttpCall;
use Phil\CalendarSync\BusyPeriod;
use Phil\CalendarSync\BusyPeriods;
use Phil\CalendarSync\CalendarConnection;
use Phil\CalendarSync\Credentials;
use Phil\CalendarSync\Exception\InvalidCalendarData;
use Phil\CalendarSync\Exception\InvalidSync;
use Phil\CalendarSync\Exception\ProviderFailed;
use Phil\CalendarSync\ICalendar\ICalendarReader;
use Phil\CalendarSync\OutboundEvent;
use Phil\CalendarSync\SyncWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(CalDav::class)]
#[CoversClass(HttpCall::class)]
final class CalDavTest extends TestCase
{
    private const array RESOLVE = ['dav.example.com' => '93.184.215.14'];

    private const string MEETING = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTART:20261110T190000Z\r\nDTEND:20261110T200000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    public function testBusyTimesAreAskedByAFreeBusyReport(): void
    {
        $recorder = new Recorder(new MockResponse("BEGIN:VCALENDAR\r\nBEGIN:VFREEBUSY\r\nFREEBUSY:20261110T190000Z/20261110T200000Z\r\nEND:VFREEBUSY\r\nEND:VCALENDAR\r\n"));
        $periods = [...$this->calDav($recorder)->busy($this->connection(), Credentials::basic('jane', 'app-password'), $this->window())];

        self::assertSame('caldav', $this->calDav($recorder)->name());
        self::assertSame([['2026-11-10T19:00:00Z', '2026-11-10T20:00:00Z']], $this->times($periods));
        self::assertSame('REPORT', $recorder->requests[0]['method']);
        self::assertSame('https://dav.example.com/calendars/jane/personal/', $recorder->requests[0]['url']);
        self::assertTrue($recorder->sent(0, 'Authorization: Basic '.base64_encode('jane:app-password')));
        self::assertTrue($recorder->sent(0, 'Depth: 1'));
        self::assertTrue($recorder->sent(0, 'Content-Type: application/xml; charset=utf-8'));
        self::assertSame('<?xml version="1.0" encoding="utf-8"?><C:free-busy-query xmlns:C="urn:ietf:params:xml:ns:caldav"><C:time-range start="20261101T000000Z" end="20261201T000000Z"/></C:free-busy-query>', $recorder->requests[0]['body']);
    }

    public function testAServerWithoutTheReportIsAskedForTheTimesOfItsEvents(): void
    {
        $recorder = new Recorder();

        foreach ([400, 404, 405, 415, 422, 501] as $status) {
            $recorder = new Recorder(new MockResponse('', ['http_code' => $status]), new MockResponse($this->multistatus("BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTART:20261110T190000Z\r\nDTEND:20261110T200000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n", '   ', "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:b\r\nDTSTART;TZID=America/Toronto:20261111T090000\r\nDURATION:PT1H\r\nSTATUS:TENTATIVE\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"), ['http_code' => 207]));
            $periods = [...$this->calDav($recorder)->busy($this->connection(), Credentials::bearer('t'), $this->window())];

            self::assertSame([['2026-11-10T19:00:00Z', '2026-11-10T20:00:00Z'], ['2026-11-11T14:00:00Z', '2026-11-11T15:00:00Z']], $this->times($periods), (string) $status);
            self::assertTrue($periods[1]->tentative);
        }

        self::assertSame('REPORT', $recorder->requests[1]['method']);
        self::assertTrue($recorder->sent(1, 'Depth: 1'));
        self::assertTrue($recorder->sent(1, 'Authorization: Bearer t'));
        self::assertSame(
            '<?xml version="1.0" encoding="utf-8"?><C:calendar-query xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">'
            .'<D:prop><C:calendar-data><C:comp name="VCALENDAR"><C:comp name="VEVENT"><C:prop name="UID"/><C:prop name="DTSTART"/>'
            .'<C:prop name="DTEND"/><C:prop name="DURATION"/><C:prop name="RRULE"/><C:prop name="RDATE"/><C:prop name="EXDATE"/>'
            .'<C:prop name="RECURRENCE-ID"/><C:prop name="STATUS"/><C:prop name="TRANSP"/></C:comp></C:comp>'
            .'<C:expand start="20261101T000000Z" end="20261201T000000Z"/></C:calendar-data></D:prop>'
            .'<C:filter><C:comp-filter name="VCALENDAR"><C:comp-filter name="VEVENT"><C:time-range start="20261101T000000Z" end="20261201T000000Z"/>'
            .'</C:comp-filter></C:comp-filter></C:filter></C:calendar-query>',
            $recorder->requests[1]['body'],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMultistatus(): iterable
    {
        yield 'empty' => [''];
        yield 'not xml' => ['<multistatus'];
        yield 'doctype' => ['<?xml version="1.0"?><!DOCTYPE d [<!ENTITY x "y">]><d:multistatus xmlns:d="DAV:"/>'];
        yield 'doctype in any case' => ['<?xml version="1.0"?><!doctype d><d:multistatus xmlns:d="DAV:"/>'];
        yield 'doctype in UTF-16' => ["\xFF\xFE".implode("\0", str_split('<!DOCTYPE d [<!ENTITY x "y">]><d:multistatus xmlns:d="DAV:"/>'))."\0"];
    }

    #[DataProvider('badMultistatus')]
    public function testAMultistatusThatCannotBeReadIsRefused(string $body): void
    {
        $recorder = new Recorder(new MockResponse('', ['http_code' => 501]), new MockResponse($body, ['http_code' => 207]));
        $this->expectExceptionObject(InvalidCalendarData::because('A CalDAV answer is an XML multistatus without a document type.'));

        [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())];
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function failedResources(): iterable
    {
        $status = static fn (string $line): string => '<d:response><d:href>/z.ics</d:href><d:status>'.$line.'</d:status></d:response>';

        yield 'busy for now' => [$status('HTTP/1.1 503 Service Unavailable'), 503];
        yield 'an error' => [$status("\n  HTTP/1.1 500 Internal Server Error\n"), 500];
        yield 'forbidden' => [$status('HTTP/1.1 403 Forbidden'), 403];
        yield 'moved' => [$status('HTTP/2 301'), 301];
        yield 'just below a success' => [$status('HTTP/1.1 199 Early'), 199];
        yield 'just above a success' => [$status('HTTP/1.1 300 Multiple Choices'), 300];
        yield 'an answer cut by the server' => ['<d:response><d:href>/</d:href><d:status>HTTP/1.1 507 Insufficient Storage</d:status><d:error><d:number-of-matches-within-limits/></d:error></d:response>', 507];
        yield 'the calendar data alone' => ['<d:response><d:href>/z.ics</d:href><d:propstat><d:prop><d:getetag>"1"</d:getetag></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat><d:propstat><d:prop><c:calendar-data/></d:prop><d:status>HTTP/1.1 503 Service Unavailable</d:status></d:propstat></d:response>', 503];
    }

    #[DataProvider('failedResources')]
    public function testOneEventTheServerCouldNotGiveFailsTheWholeRead(string $failed, int $status): void
    {
        foreach ([[$failed, $this->response(self::MEETING)], [$this->response(self::MEETING), $failed]] as $responses) {
            try {
                $this->read(...$responses);
                self::fail('Read.');
            } catch (ProviderFailed $providerFailed) {
                self::assertSame(\sprintf('The calendar service "caldav" answered in part: HTTP %d for one of its events.', $status), $providerFailed->getMessage());
                self::assertSame(['caldav', null], [$providerFailed->provider, $providerFailed->status]);
                self::assertFalse($providerFailed->isUnauthorized(), 'one event refused is not the credentials refused');
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function harmlessStatuses(): iterable
    {
        yield 'not found' => ['<d:response><d:href>/z.ics</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>'];
        yield 'gone' => ['<d:response><d:href>/z.ics</d:href><d:status>HTTP/1.1 410 Gone</d:status></d:response>'];
        yield 'without calendar data' => ['<d:response><d:href>/z.ics</d:href><d:propstat><d:prop><c:calendar-data/></d:prop><d:status>HTTP/1.1 404 Not Found</d:status></d:propstat></d:response>'];
        yield 'any success' => ['<d:response><d:href>/z.ics</d:href><d:status>HTTP/1.1 299 Fine</d:status></d:response>'];
        yield 'another property failed' => ['<d:response><d:href>/z.ics</d:href><d:propstat><d:prop><d:displayname/></d:prop><d:status>HTTP/1.1 503 Service Unavailable</d:status></d:propstat></d:response>'];
    }

    #[DataProvider('harmlessStatuses')]
    public function testAnEventThatIsGoneLeavesTheOthersRead(string $other): void
    {
        foreach ([[$other, $this->response(self::MEETING)], [$this->response(self::MEETING), $other]] as $responses) {
            self::assertSame([['2026-11-10T19:00:00Z', '2026-11-10T20:00:00Z']], $this->times($this->read(...$responses)));
        }
    }

    public function testAnotherPropertyThatFailedBesideTheCalendarDataChangesNothing(): void
    {
        foreach (['404 Not Found', '503 Service Unavailable'] as $status) {
            $other = '<d:propstat><d:prop><d:displayname/></d:prop><d:status>HTTP/1.1 '.$status.'</d:status></d:propstat>';
            $response = str_replace('</d:response>', $other.'</d:response>', $this->response(self::MEETING));

            self::assertSame([['2026-11-10T19:00:00Z', '2026-11-10T20:00:00Z']], $this->times($this->read($response)));
        }
    }

    public function testTheNamespacesAreKnownWhateverTheirPrefixes(): void
    {
        $answer = static fn (string $status): string => '<multistatus xmlns="DAV:"><response><href>/x.ics</href><propstat><prop><data:calendar-data xmlns:data="urn:ietf:params:xml:ns:caldav">'.self::MEETING.'</data:calendar-data></prop><status>'.$status.'</status></propstat></response></multistatus>';
        $missing = new MockResponse('', ['http_code' => 501]);
        $calDav = $this->calDav(new Recorder($missing, new MockResponse($answer('HTTP/1.1 200 OK'), ['http_code' => 207]), clone $missing, new MockResponse($answer('HTTP/1.1 503 Service Unavailable'), ['http_code' => 207])));

        self::assertCount(1, [...$calDav->busy($this->connection(), Credentials::none(), $this->window())]);

        $this->expectExceptionObject(ProviderFailed::partial('caldav', 503));
        [...$calDav->busy($this->connection(), Credentials::none(), $this->window())];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherRoots(): iterable
    {
        yield 'another element' => ['<d:error xmlns:d="DAV:"/>'];
        yield 'another namespace' => ['<multistatus xmlns="urn:x"/>'];
    }

    #[DataProvider('otherRoots')]
    public function testAnAnswerThatIsNoMultistatusIsNotAnEmptyCalendar(string $body): void
    {
        $recorder = new Recorder(new MockResponse('', ['http_code' => 501]), new MockResponse($body, ['http_code' => 207]));
        $this->expectExceptionObject(InvalidCalendarData::because('The root of a CalDAV answer is DAV:multistatus.'));

        [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())];
    }

    public function testAStatusThatCannotBeReadIsRefused(): void
    {
        foreach (['BROKEN HTTP/1.1 200 OK', 'HTTP/1.1 OK', 'HTTP/1.1 2000', ''] as $line) {
            try {
                $this->read($this->response(self::MEETING), '<d:response><d:href>/z.ics</d:href><d:status>'.$line.'</d:status></d:response>');
                self::fail($line);
            } catch (InvalidCalendarData $invalidCalendarData) {
                self::assertSame('A status of a CalDAV answer cannot be read.', $invalidCalendarData->getMessage());
            }
        }
    }

    public function testTheRepeatedEventsOfAllTheCalendarDataShareOneBudget(): void
    {
        $repeated = "BEGIN:VCALENDAR\r\n".str_repeat("BEGIN:VEVENT\r\nDTSTART:20261101T000000Z\r\nRRULE:FREQ=YEARLY;COUNT=1\r\nEND:VEVENT\r\n", ICalendarReader::MAX_RULES / 2)."END:VCALENDAR\r\n";
        $recorder = new Recorder(new MockResponse('', ['http_code' => 501]), new MockResponse($this->multistatus($repeated, $repeated, $repeated), ['http_code' => 207]));
        $this->expectExceptionObject(InvalidCalendarData::because('A calendar repeats 1000 events at most.'));

        [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())];
    }

    public function testTheBusyPeriodsOfAllTheCalendarDataShareOneBudget(): void
    {
        $half = $this->busyTimes('20261110T190000Z/PT1H', BusyPeriods::MAX / 2);
        // A period outside the window is not kept, so it does not count.
        $outside = $this->busyTimes('20201110T190000Z/PT1H', 1);
        $one = $this->busyTimes('20261110T190000Z/PT1H', 1);
        $answer = new MockResponse($this->multistatus($half, $outside, $half), ['http_code' => 207]);
        $past = new MockResponse($this->multistatus($half, $half, $one), ['http_code' => 207]);
        $missing = new MockResponse('', ['http_code' => 501]);
        $calDav = $this->calDav(new Recorder($missing, $answer, clone $missing, clone $answer, clone $missing, $past));

        self::assertCount(BusyPeriods::MAX, [...$calDav->busy($this->connection(), Credentials::none(), $this->window())]);
        self::assertCount(BusyPeriods::MAX, [...$calDav->busy($this->connection(), Credentials::none(), $this->window())]);

        $this->expectExceptionObject(InvalidCalendarData::because('A calendar gives 10000 busy periods in a window at most.'));

        [...$calDav->busy($this->connection(), Credentials::none(), $this->window())];
    }

    public function testAnEventIsPutUnderAHashedNameAndDeleted(): void
    {
        $recorder = new Recorder(new MockResponse('', ['http_code' => 201]), new MockResponse('', ['http_code' => 204]), new MockResponse('', ['http_code' => 404]), new MockResponse('', ['http_code' => 410]));
        $calDav = $this->calDav($recorder);
        $event = new OutboundEvent('../../evil', 'Session', new DateTimeImmutable('2026-11-10T19:00:00Z'), new DateTimeImmutable('2026-11-10T20:00:00Z'));
        $calDav->put(new CalendarConnection('c', 'caldav', 'https://dav.example.com/calendars/jane/personal'), Credentials::bearer('t'), $event);
        $calDav->remove($this->connection(), Credentials::bearer('t'), '../../evil');
        $calDav->remove($this->connection(), Credentials::bearer('t'), '../../evil');
        $calDav->remove($this->connection(), Credentials::bearer('t'), '../../evil');

        $resource = 'https://dav.example.com/calendars/jane/personal/'.hash('sha256', '../../evil').'.ics';

        self::assertSame(['PUT', 'DELETE', 'DELETE', 'DELETE'], array_column($recorder->requests, 'method'));
        self::assertSame([$resource, $resource], [$recorder->requests[0]['url'], $recorder->requests[1]['url']]);
        self::assertTrue($recorder->sent(0, 'Content-Type: text/calendar; charset=utf-8'));
        self::assertStringContainsString("UID:../../evil\r\nDTSTAMP:20261101T120000Z\r\nDTSTART:20261110T190000Z", $recorder->requests[0]['body']);
    }

    public function testAnAnswerToAWriteThatIsAnErrorIsAFailure(): void
    {
        $this->expectExceptionObject(ProviderFailed::status('caldav', 412));

        $this->calDav(new Recorder(new MockResponse('', ['http_code' => 412])))->put($this->connection(), Credentials::none(), new OutboundEvent('u', 'T', new DateTimeImmutable('2026-11-10T19:00:00Z'), new DateTimeImmutable('2026-11-10T20:00:00Z')));
    }

    public function testARefusedReportIsAFailure(): void
    {
        $this->expectExceptionObject(ProviderFailed::unauthorized('caldav', 401));

        [...$this->calDav(new Recorder(new MockResponse('', ['http_code' => 401])))->busy($this->connection(), Credentials::none(), $this->window())];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCollections(): iterable
    {
        yield 'plain http' => ['http://dav.example.com/cal/'];
        yield 'a query' => ['https://dav.example.com/cal/?a=b'];
        yield 'a fragment' => ['https://dav.example.com/cal/#a'];
        yield 'an ip' => ['https://10.0.0.1/cal/'];
        yield 'not an address' => ['calendar'];
    }

    #[DataProvider('badCollections')]
    public function testACollectionIsAnHttpsAddress(string $calendar): void
    {
        $recorder = new Recorder();
        $this->expectExceptionObject(InvalidSync::because('The calendar of a "caldav" connection is the https address of a collection.'));

        try {
            [...$this->calDav($recorder)->busy(new CalendarConnection('c', 'caldav', $calendar), Credentials::none(), $this->window())];
        } finally {
            self::assertSame([], $recorder->requests);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function privateAddresses(): iterable
    {
        yield 'a private network' => ['10.0.0.1'];
        yield 'a private network in an IPv4-mapped IPv6 address' => ['::ffff:10.0.0.1'];
        yield 'a private network in a 6to4 IPv6 address' => ['2002:a00:1::1'];
        yield 'a private network in a Teredo IPv6 address' => ['2001:0:4136:e378:8000:63bf:f5ff:fffe'];
        yield 'a private network in a NAT64 IPv6 address' => ['64:ff9b::a00:1'];
    }

    #[DataProvider('privateAddresses')]
    public function testAHostOnAPrivateNetworkIsRefused(string $ip): void
    {
        $recorder = new Recorder(new MockResponse('BEGIN:VCALENDAR'));
        $calDav = new CalDav($recorder->client, ['dav.example.com' => $ip]);
        $this->expectExceptionObject(ProviderFailed::unreachable('caldav'));

        try {
            [...$calDav->busy($this->connection(), Credentials::basic('jane', 'secret'), $this->window())];
        } finally {
            self::assertSame([], $recorder->requests);
        }
    }

    public function testARedirectIsNotFollowed(): void
    {
        $recorder = new Recorder(new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location' => 'https://other.example.com/']]));
        $this->expectExceptionObject(ProviderFailed::status('caldav', 301));

        try {
            [...$this->calDav($recorder)->busy($this->connection(), Credentials::basic('jane', 'secret'), $this->window())];
        } finally {
            self::assertCount(1, $recorder->requests);
        }
    }

    public function testAnAnswerTooLargeIsRefused(): void
    {
        $recorder = new Recorder(new MockResponse([str_repeat('a', HttpCall::MAX_BYTES), 'b']));
        $this->expectExceptionObject(InvalidCalendarData::because('An answer of a calendar service is 10485760 bytes at most.'));

        [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())];
    }

    public function testAnAnswerOfTheMostBytesIsRead(): void
    {
        // Lines of 16 KiB of an unknown property fill the answer: few lines, read fast, up to the last byte allowed.
        $line = 'X-PAD:'.str_repeat('a', 16_376)."\r\n";
        $body = "BEGIN:VCALENDAR\r\n".str_repeat($line, intdiv(HttpCall::MAX_BYTES - 32, \strlen($line)));
        $body .= 'X-PAD:'.str_repeat('a', HttpCall::MAX_BYTES - \strlen($body) - 23)."\r\nEND:VCALENDAR\r\n";
        self::assertSame(HttpCall::MAX_BYTES, \strlen($body));
        $recorder = new Recorder(new MockResponse([substr($body, 0, 17), substr($body, 17)]));

        self::assertSame([], [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())]);
    }

    public function testATransportErrorIsAFailureThatHidesTheAddress(): void
    {
        $recorder = new Recorder(new MockResponse('', ['error' => 'Could not resolve https://dav.example.com/secret']));

        try {
            [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())];
            self::fail('Read.');
        } catch (ProviderFailed $providerFailed) {
            self::assertSame('The calendar service "caldav" could not be read.', $providerFailed->getMessage());
            self::assertNull($providerFailed->getPrevious());
        }
    }

    private function calDav(Recorder $recorder): CalDav
    {
        return new CalDav($recorder->client, self::RESOLVE, new MockClock(new DateTimeImmutable('2026-11-01T12:00:00Z')));
    }

    private function connection(): CalendarConnection
    {
        return new CalendarConnection('c1', 'caldav', 'https://dav.example.com/calendars/jane/personal/', new DateTimeZone('America/Toronto'));
    }

    private function window(): SyncWindow
    {
        return new SyncWindow(new DateTimeImmutable('2026-11-01T00:00:00Z'), new DateTimeImmutable('2026-12-01T00:00:00Z'));
    }

    private function busyTimes(string $period, int $count): string
    {
        return "BEGIN:VCALENDAR\r\nBEGIN:VFREEBUSY\r\n".str_repeat('FREEBUSY:'.$period."\r\n", $count)."END:VFREEBUSY\r\nEND:VCALENDAR\r\n";
    }

    /**
     * The busy periods of a `calendar-query` answered with these responses.
     *
     * @return array<BusyPeriod>
     */
    private function read(string ...$responses): array
    {
        $body = '<d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">'.implode('', $responses).'</d:multistatus>';
        $recorder = new Recorder(new MockResponse('', ['http_code' => 501]), new MockResponse($body, ['http_code' => 207]));

        return [...$this->calDav($recorder)->busy($this->connection(), Credentials::none(), $this->window())];
    }

    private function response(string $calendar): string
    {
        return '<d:response><d:href>/x.ics</d:href><d:propstat><d:prop><c:calendar-data>'.htmlspecialchars($calendar, \ENT_XML1 | \ENT_QUOTES).'</c:calendar-data></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
    }

    private function multistatus(string ...$calendars): string
    {
        $responses = array_map($this->response(...), $calendars);

        return '<?xml version="1.0" encoding="utf-8"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">'.implode('', $responses).'<d:response><d:href>/y</d:href><x:calendar-data xmlns:x="urn:other">BEGIN:VCALENDAR</x:calendar-data></d:response></d:multistatus>';
    }

    /**
     * @param array<BusyPeriod> $periods
     *
     * @return array<array{string, string}>
     */
    private function times(array $periods): array
    {
        return array_map(static fn (BusyPeriod $period): array => [$period->start->format('Y-m-d\TH:i:s\Z'), $period->end->format('Y-m-d\TH:i:s\Z')], $periods);
    }
}
