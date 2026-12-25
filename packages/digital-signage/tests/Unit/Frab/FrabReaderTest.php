<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Frab;

use Phil\DigitalSignage\Exception\InvalidProgramme;
use Phil\DigitalSignage\Frab\FrabReader;
use Phil\DigitalSignage\Programme\Talk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FrabReader::class)]
final class FrabReaderTest extends TestCase
{
    private const string XML = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <schedule>
          <generator name="frab"/>
          <version>1.0</version>
          <conference>
            <acronym>con26</acronym>
            <title>  Summer   Con </title>
            <time_zone_name>America/Toronto</time_zone_name>
          </conference>
          <day index="1" date="2026-07-04">
            <room name="Hall B">
              <event guid="b-2" id="12">
                <date>2026-07-04T11:00:00-04:00</date>
                <start>11:00</start>
                <duration>01:30</duration>
                <room>Hall B</room>
                <title>Workshop</title>
                <subtitle>Bring a laptop</subtitle>
                <track>Making</track>
                <type>workshop</type>
                <language>fr</language>
                <persons><person id="1">Ada</person><person id="2">   </person><person id="3">Grace</person></persons>
              </event>
            </room>
            <room name="Hall A">
              <event guid="" id="11">
                <date>2026-07-04T10:00:00-04:00</date>
                <duration>00:45:00</duration>
                <room>  </room>
                <title>Opening</title>
              </event>
              <event guid="a-3" id="13">
                <date>2026-07-04T15:00:00Z</date>
                <duration>00:30</duration>
                <room>Hall C</room>
                <title>Moved</title>
              </event>
            </room>
          </day>
        </schedule>
        XML;

    private const string JSON = <<<'JSON'
        {"schedule": {"version": "1.0", "conference": {
          "title": "Winter Con", "time_zone_name": "Europe/Berlin",
          "rooms": [{"name": "Ada"}, {"name": "Borg"}],
          "days": [{"index": 1, "rooms": {
            "Borg": [{"guid": "g-1", "id": 7, "date": "2026-12-27T11:00:00+01:00", "duration": "01:00", "room": "Borg",
                      "title": "Talk", "subtitle": null, "track": "Ethics", "type": "lecture", "language": "en",
                      "persons": [{"public_name": "Grace", "name": "G."}, {"name": "Linus"}, "Margaret", {"id": 3}]}],
            "Ada": [{"id": 8, "date": "2026-12-27T10:00:00+01:00", "duration": "00:20", "title": "Lightning"}]
          }}]
        }}}
        JSON;

    public function testItReadsAnXmlSchedule(): void
    {
        $programme = new FrabReader()->readXml(self::XML);

        self::assertSame('Summer Con', $programme->title);
        self::assertSame('America/Toronto', $programme->timeZone->getName());
        self::assertSame(['Hall B', 'Hall A', 'Hall C'], $programme->rooms);
        self::assertSame(['11', 'b-2', 'a-3'], array_map(static fn (Talk $talk): string => $talk->id, $programme->talks));

        [$opening, $workshop, $moved] = $programme->talks;
        self::assertSame('Hall A', $opening->room);
        self::assertSame('2026-07-04T10:00:00-04:00', $opening->startsAt->format(\DATE_ATOM));
        self::assertSame('2026-07-04T10:45:00-04:00', $opening->endsAt->format(\DATE_ATOM));
        self::assertSame(['', '', '', ''], [$opening->subtitle, $opening->track, $opening->type, $opening->language]);
        self::assertSame([], $opening->speakers);

        self::assertSame('Workshop', $workshop->title);
        self::assertSame('Hall B', $workshop->room);
        self::assertSame('2026-07-04T12:30:00-04:00', $workshop->endsAt->format(\DATE_ATOM));
        self::assertSame(['Bring a laptop', 'Making', 'workshop', 'fr'], [$workshop->subtitle, $workshop->track, $workshop->type, $workshop->language]);
        self::assertSame(['Ada', 'Grace'], $workshop->speakers);

        self::assertSame('Hall C', $moved->room);
        self::assertSame('2026-07-04T15:30:00+00:00', $moved->endsAt->format(\DATE_ATOM));
    }

    public function testItReadsAJsonSchedule(): void
    {
        $programme = new FrabReader()->readJson(self::JSON);

        self::assertSame('Winter Con', $programme->title);
        self::assertSame('Europe/Berlin', $programme->timeZone->getName());
        self::assertSame(['Ada', 'Borg'], $programme->rooms);

        [$lightning, $talk] = $programme->talks;
        self::assertSame('8', $lightning->id);
        self::assertSame('Ada', $lightning->room);
        self::assertSame('2026-12-27T10:20:00+01:00', $lightning->endsAt->format(\DATE_ATOM));
        self::assertSame('g-1', $talk->id);
        self::assertSame('', $talk->subtitle);
        self::assertSame(['Ethics', 'lecture', 'en'], [$talk->track, $talk->type, $talk->language]);
        self::assertSame(['Grace', 'Linus', 'Margaret'], $talk->speakers);
    }

    public function testItTellsBothFormsApartByTheirFirstCharacter(): void
    {
        $reader = new FrabReader();

        self::assertSame('Winter Con', $reader->read(" \n".self::JSON)->title);
        self::assertSame('Summer Con', $reader->read(self::XML)->title);
    }

    public function testAReaderReadsEachScheduleAfresh(): void
    {
        $reader = new FrabReader();
        $reader->readXml(self::XML);

        $programme = $reader->readJson(self::JSON);

        self::assertSame(['Ada', 'Borg'], $programme->rooms);
        self::assertCount(2, $programme->talks);
        self::assertCount(3, $reader->readXml(self::XML)->talks);
    }

    public function testASchedulesWithoutTimeZoneOrTitleIsInUtc(): void
    {
        $programme = new FrabReader()->readJson('{"schedule": {"conference": {}}}');

        self::assertSame('', $programme->title);
        self::assertSame('UTC', $programme->timeZone->getName());
        self::assertSame([], $programme->rooms);
        self::assertSame([], $programme->talks);

        $programme = new FrabReader()->readXml('<schedule><day><room name=""/></day></schedule>');
        self::assertSame('UTC', $programme->timeZone->getName());
        self::assertSame([], $programme->rooms);
    }

    public function testADocumentOfEightMebibytesIsRead(): void
    {
        $xml = '<schedule/>';
        $json = '{"schedule": {"conference": {}}}';

        self::assertSame([], new FrabReader()->readXml($xml.str_repeat(' ', FrabReader::MAX_BYTES - \strlen($xml)))->talks);
        self::assertSame([], new FrabReader()->readJson($json.str_repeat(' ', FrabReader::MAX_BYTES - \strlen($json)))->talks);
    }

    public function testALargerDocumentIsRefused(): void
    {
        $this->expectExceptionObject(InvalidProgramme::because('it is larger than 8 MiB.'));

        new FrabReader()->readXml('<schedule/>'.str_repeat(' ', FrabReader::MAX_BYTES));
    }

    public function testALargerJsonDocumentIsRefused(): void
    {
        $this->expectExceptionObject(InvalidProgramme::because('it is larger than 8 MiB.'));

        new FrabReader()->readJson('{}'.str_repeat(' ', FrabReader::MAX_BYTES - 1));
    }

    public function testTheBoundsOfASchedule(): void
    {
        $rooms = [];
        $events = [];

        for ($i = 0; $i < FrabReader::MAX_ROOMS; ++$i) {
            $rooms[] = ['name' => 'Room '.$i];
        }

        for ($i = 0; $i < FrabReader::MAX_TALKS; ++$i) {
            $events[] = self::event((string) $i);
        }

        $rooms[0] = ['name' => 'A'];
        $events[0]['persons'] = array_fill(0, FrabReader::MAX_SPEAKERS, 'Ada');
        $events[1]['duration'] = '24:00';
        $programme = new FrabReader()->readJson(self::schedule($events, $rooms));

        self::assertCount(FrabReader::MAX_ROOMS, $programme->rooms);
        self::assertCount(FrabReader::MAX_TALKS, $programme->talks);
    }

    public function testMoreRoomsAreRefused(): void
    {
        $rooms = array_map(static fn (int $i): array => ['name' => 'Room '.$i], range(1, FrabReader::MAX_ROOMS));

        $this->expectExceptionObject(InvalidProgramme::because('it has more than 200 rooms.'));

        new FrabReader()->readJson(self::schedule([], $rooms));
    }

    public function testMoreTalksAreRefused(): void
    {
        $events = array_map(static fn (int $i): array => self::event((string) $i), range(0, FrabReader::MAX_TALKS));

        $this->expectExceptionObject(InvalidProgramme::because('it has more than 5,000 events.'));

        new FrabReader()->readJson(self::schedule($events));
    }

    public function testMorePersonsAreRefused(): void
    {
        $this->expectExceptionObject(InvalidProgramme::because('the event e has more than 50 persons.'));

        new FrabReader()->readJson(self::schedule([['persons' => array_fill(0, FrabReader::MAX_SPEAKERS + 1, 'Ada')] + self::event('e')]));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedXml(): iterable
    {
        yield 'empty' => ['', 'it is not an XML document whose root is <schedule>.'];
        yield 'not XML' => ['schedule', 'it is not an XML document whose root is <schedule>.'];
        yield 'another root' => ['<programme/>', 'it is not an XML document whose root is <schedule>.'];
        yield 'a document type' => ['<!DOCTYPE schedule><schedule/>', 'a document type or an entity is never read.'];
        yield 'a document type in UTF-16' => ["\xFF\xFE".implode("\0", str_split('<!DOCTYPE schedule [<!ENTITY x "y">]><schedule/>'))."\0", 'a document type or an entity is never read.'];
        yield 'an entity' => ['<schedule><!entity x "y"></schedule>', 'a document type or an entity is never read.'];
        yield 'an event without room' => [
            '<schedule><day><room><event id="1"><date>2026-07-04T10:00:00Z</date><duration>00:10</duration><title>T</title></event></room></day></schedule>',
            'an event has no room.',
        ];
        yield 'a time zone that is not one' => ['<schedule><conference><time_zone_name>Mars/Olympus</time_zone_name></conference></schedule>', 'its time zone is not a time zone name.'];
        yield 'a long title' => ['<schedule><conference><title>'.str_repeat('a', 501).'</title></conference></schedule>', 'the conference title is not UTF-8 text of 500 characters at most.'];
        yield 'a long room name' => ['<schedule><day><room name="'.str_repeat('a', 201).'"/></day></schedule>', 'a room name is not UTF-8 text of 200 characters at most.'];
    }

    #[DataProvider('refusedXml')]
    public function testAnXmlDocumentIsRefused(string $xml, string $reason): void
    {
        $this->expectExceptionObject(InvalidProgramme::because($reason));

        new FrabReader()->readXml($xml);
    }

    public function testParsingErrorsAreNotLeftBehind(): void
    {
        foreach ([false, true] as $internal) {
            $previous = libxml_use_internal_errors($internal);

            try {
                new FrabReader()->readXml('<schedule>');
            } catch (InvalidProgramme) {
            }

            self::assertSame([], libxml_get_errors());
            self::assertSame($internal, libxml_use_internal_errors($previous));
        }
    }

    public function testJsonIsReadToThirtyTwoLevels(): void
    {
        $nested = static fn (int $levels): string => '{"schedule": {"conference": {"extra": '.str_repeat('[', $levels).'1'.str_repeat(']', $levels).'}}}';

        self::assertSame([], new FrabReader()->readJson($nested(28))->talks);

        $this->expectExceptionObject(InvalidProgramme::because('it is not JSON.'));

        new FrabReader()->readJson($nested(29));
    }

    public function testRoomsWithoutNameAreLeftOut(): void
    {
        $programme = new FrabReader()->readJson('{"schedule": {"conference": {"rooms": [{"name": " "}, {}], "days": [{"rooms": {"": [], "B": []}}]}}}');

        self::assertSame(['B'], $programme->rooms);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedJson(): iterable
    {
        yield 'not JSON' => ['{', 'it is not JSON.'];
        yield 'too deep' => [str_repeat('[', 40).str_repeat(']', 40), 'it is not JSON.'];
        yield 'a list' => ['[1]', 'the document is not an object.'];
        yield 'no schedule' => ['{"conference": {}}', 'schedule is not an object.'];
        yield 'no conference' => ['{"schedule": {"version": "1"}}', 'schedule.conference is not an object.'];
        yield 'a conference list' => ['{"schedule": {"conference": [1]}}', 'schedule.conference is not an object.'];
        yield 'rooms not a list' => ['{"schedule": {"conference": {"rooms": {"a": 1}}}}', 'conference.rooms is not a list.'];
        yield 'a room not an object' => ['{"schedule": {"conference": {"rooms": ["Ada"]}}}', 'a room is not an object.'];
        yield 'a room name not a string' => ['{"schedule": {"conference": {"rooms": [{"name": 1.5}]}}}', 'a room name is not a string.'];
        yield 'days not a list' => ['{"schedule": {"conference": {"days": {"a": 1}}}}', 'conference.days is not a list.'];
        yield 'a day not an object' => ['{"schedule": {"conference": {"days": [1]}}}', 'a day is not an object.'];
        yield 'the rooms of a day a list' => ['{"schedule": {"conference": {"days": [{"rooms": [1]}]}}}', 'the rooms of a day is not an object.'];
        yield 'events not a list' => ['{"schedule": {"conference": {"days": [{"rooms": {"A": {"a": 1}}}]}}}', 'the events of a room is not a list.'];
        yield 'an event not an object' => ['{"schedule": {"conference": {"days": [{"rooms": {"A": [1]}}]}}}', 'an event is not an object.'];
        yield 'persons not a list' => [self::schedule([['persons' => ['a' => 'Ada']] + self::event('e')]), 'the persons of an event is not a list.'];
        yield 'a person name not a string' => [self::schedule([['persons' => [['name' => true]]] + self::event('e')]), 'a person name is not a string.'];
        yield 'a person neither a name nor an object' => [self::schedule([['persons' => [false]] + self::event('e')]), 'a person name is not a string.'];
        yield 'a field not a string' => [self::schedule([['title' => ['T']] + self::event('e')]), 'the title of an event is not a string.'];
        yield 'a title not a string' => ['{"schedule": {"conference": {"title": false}}}', 'conference.title is not a string.'];
        yield 'a time zone not a string' => ['{"schedule": {"conference": {"time_zone_name": 1.5}}}', 'conference.time_zone_name is not a string.'];
        yield 'neither guid nor id' => [self::schedule([['id' => null] + self::event('')]), 'an event has neither a guid nor an id.'];
        yield 'twice the same event' => [self::schedule([self::event('e'), self::event('e')]), 'the event e appears twice.'];
        yield 'no title' => [self::schedule([['title' => ' '] + self::event('e')]), 'the event e has no title.'];
        yield 'a long identifier' => [self::schedule([self::event(str_repeat('e', 101))]), 'an event identifier is not UTF-8 text of 100 characters at most.'];
        yield 'not UTF-8' => [self::schedule([['title' => "\u{FFFD}"] + self::event('e')], replaceReplacementCharacterBy: "\xFF"), 'it is not JSON.'];
        yield 'a long event title' => [self::schedule([['title' => str_repeat('t', 501)] + self::event('e')]), 'an event title is not UTF-8 text of 500 characters at most.'];
        yield 'a long subtitle' => [self::schedule([['subtitle' => str_repeat('s', 501)] + self::event('e')]), 'an event subtitle is not UTF-8 text of 500 characters at most.'];
        yield 'a long track' => [self::schedule([['track' => str_repeat('t', 201)] + self::event('e')]), 'an event track is not UTF-8 text of 200 characters at most.'];
        yield 'a long type' => [self::schedule([['type' => str_repeat('t', 201)] + self::event('e')]), 'an event type is not UTF-8 text of 200 characters at most.'];
        yield 'a long language' => [self::schedule([['language' => str_repeat('l', 201)] + self::event('e')]), 'an event language is not UTF-8 text of 200 characters at most.'];
        yield 'a long person name' => [self::schedule([['persons' => [str_repeat('p', 201)]] + self::event('e')]), 'a person name is not UTF-8 text of 200 characters at most.'];
        yield 'a date without offset' => [self::schedule([['date' => '2026-07-04T10:00:00'] + self::event('e')]), 'the event e has no date with its offset, such as 2026-07-04T10:00:00-04:00.'];
        yield 'an impossible date' => [self::schedule([['date' => '2026-02-30T10:00:00Z'] + self::event('e')]), 'the event e has no date with its offset, such as 2026-07-04T10:00:00-04:00.'];
        yield 'a date with a suffix' => [self::schedule([['date' => '2026-07-04T10:00:00Zjunk'] + self::event('e')]), 'the event e has no date with its offset, such as 2026-07-04T10:00:00-04:00.'];
        yield 'a duration in minutes' => [self::schedule([['duration' => '45'] + self::event('e')]), 'the event e has no duration such as 00:45.'];
        yield 'a duration with a prefix' => [self::schedule([['duration' => 'x00:45'] + self::event('e')]), 'the event e has no duration such as 00:45.'];
        yield 'a duration with a suffix' => [self::schedule([['duration' => '00:45x'] + self::event('e')]), 'the event e has no duration such as 00:45.'];
        yield 'a duration of 60 minutes' => [self::schedule([['duration' => '00:60'] + self::event('e')]), 'the event e has no duration such as 00:45.'];
        yield 'a duration of 60 seconds' => [self::schedule([['duration' => '00:10:60'] + self::event('e')]), 'the event e has no duration such as 00:45.'];
        yield 'a duration of three digits' => [self::schedule([['duration' => '100:00'] + self::event('e')]), 'the event e has no duration such as 00:45.'];
        yield 'a duration over a day' => [self::schedule([['duration' => '24:01'] + self::event('e')]), 'the event e lasts more than 24 hours.'];
    }

    #[DataProvider('refusedJson')]
    public function testAJsonDocumentIsRefused(string $json, string $reason): void
    {
        $this->expectExceptionObject(InvalidProgramme::because($reason));

        new FrabReader()->readJson($json);
    }

    public function testDatesAndDurationsAroundTheirValue(): void
    {
        $talk = new FrabReader()->readJson(self::schedule([['date' => ' 2026-07-04T23:30:00+02:00 ', 'duration' => ' 9:05 '] + self::event('e')]))->talks[0];

        self::assertSame('2026-07-04T23:30:00+02:00', $talk->startsAt->format(\DATE_ATOM));
        self::assertSame('2026-07-05T08:35:00+02:00', $talk->endsAt->format(\DATE_ATOM));
    }

    public function testAnIdentifierFallsBackFromTheGuidToTheId(): void
    {
        $talks = new FrabReader()->readJson(self::schedule([['guid' => '', 'id' => 4] + self::event('x'), ['guid' => ' g ', 'id' => 5] + self::event('y')]))->talks;

        self::assertSame(['4', 'g'], array_map(static fn (Talk $talk): string => $talk->id, $talks));
    }

    /**
     * @return array<string, mixed>
     */
    private static function event(string $id): array
    {
        return ['guid' => $id, 'date' => '2026-07-04T10:00:00Z', 'duration' => '00:10', 'room' => 'A', 'title' => 'T'];
    }

    /**
     * @param list<array<string, mixed>> $events
     * @param list<array{name: string}>  $rooms
     */
    private static function schedule(array $events, array $rooms = [], string $replaceReplacementCharacterBy = "\u{FFFD}"): string
    {
        $json = json_encode(['schedule' => ['conference' => ['rooms' => $rooms, 'days' => [['rooms' => ['A' => $events]]]]]], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);

        return str_replace("\u{FFFD}", $replaceReplacementCharacterBy, $json);
    }
}
