<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application\Frab;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ConventionBundle\Application\Frab\FrabConference;
use Phil\ConventionBundle\Application\Frab\FrabExport;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Contract\PublicNames;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(FrabExport::class)]
#[CoversClass(FrabConference::class)]
final class FrabExportTest extends TestCase implements PublicNames
{
    private InMemoryProgrammeStore $store;

    private FrabConference $conference;

    private Session $dungeon;

    private Session $inquiry;

    private Session $night;

    private Session $brunch;

    private Session $workshop;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryProgrammeStore();
        $programme = new Programme($this->store, new MockClock('2027-04-01 12:00:00', 'UTC'));
        $zone = new DateTimeZone('America/Toronto');
        $hall = $programme->addRoom('Hall', 4);
        $bar = $programme->addRoom('Bar & café', 2);
        // Given in UTC, written in the convention's time zone.
        $morning = $programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 13:00 UTC'), new DateTimeImmutable('2027-05-01 17:00 UTC'));
        $late = $programme->addSlot('Nuit', new DateTimeImmutable('2027-05-01 22:00', $zone), new DateTimeImmutable('2027-05-02 01:30', $zone));
        $sunday = $programme->addSlot('Dimanche', new DateTimeImmutable('2027-05-02 10:00', $zone), new DateTimeImmutable('2027-05-02 11:15', $zone));
        $this->inquiry = $programme->schedule('Enquête <à> deux', $morning->id, $hall->id, language: 'fr-CA');
        $this->dungeon = $programme->schedule('Donjon', $morning->id, $bar->id, 2, fee: new Fee(1500, 'CAD'));
        $this->night = $programme->schedule('Nuit blanche', $late->id, $hall->id);
        $this->brunch = $programme->schedule('Brunch', $sunday->id, $hall->id);
        // Later on Sunday, in a room whose name sorts first and that Saturday never used.
        $workshop = $programme->addSlot('Atelier', new DateTimeImmutable('2027-05-02 10:30', $zone), new DateTimeImmutable('2027-05-02 12:29', $zone));
        $this->workshop = $programme->schedule('Peinture', $workshop->id, $programme->addRoom('Atelier', 1)->id);
        $programme->signUp($this->workshop->id, 'blank', Role::GameMaster);
        $programme->signUp($this->dungeon->id, 'gm-2', Role::GameMaster, 2);
        $programme->signUp($this->dungeon->id, 'gm-1', Role::GameMaster, 1);
        $programme->signUp($this->dungeon->id, 'player', order: 'A-1');
        $programme->signUp($this->inquiry->id, 'secret', Role::GameMaster);

        $this->conference = new FrabConference('GA27', 'Gnome & Archiviste 2027', $zone, '2027-04-01 v3', 'https://example.org/programme');
    }

    #[Override]
    public function publicName(string $person): ?string
    {
        return match ($person) {
            'gm-1' => ' Ana ',
            'gm-2' => 'Ben',
            'player' => 'Never listed',
            'blank' => '  ',
            default => null,
        };
    }

    public function testTheJsonSchedule(): void
    {
        $json = new FrabExport($this->store, $this)->json($this->conference);

        self::assertSame([
            'generator' => ['name' => 'phil/convention-bundle'],
            'schedule' => [
                'version' => '2027-04-01 v3',
                'base_url' => 'https://example.org/programme',
                'conference' => [
                    'acronym' => 'GA27',
                    'title' => 'Gnome & Archiviste 2027',
                    'start' => '2027-05-01',
                    'end' => '2027-05-02',
                    'timeslot_duration' => '00:15',
                    'time_zone_name' => 'America/Toronto',
                    'base_url' => 'https://example.org/programme',
                    'daysCount' => 2,
                    'rooms' => [['name' => 'Atelier'], ['name' => 'Bar & café'], ['name' => 'Hall']],
                    'days' => [
                        [
                            'index' => 1,
                            'date' => '2027-05-01',
                            'day_start' => '2027-05-01T09:00:00-04:00',
                            'day_end' => '2027-05-02T01:30:00-04:00',
                            'rooms' => [
                                'Bar & café' => [$this->event($this->dungeon, '2027-05-01T09:00:00-04:00', '04:00', 'Bar & café', persons: ['Ana', 'Ben'])],
                                'Hall' => [
                                    $this->event($this->inquiry, '2027-05-01T09:00:00-04:00', '04:00', 'Hall', 'fr-CA'),
                                    $this->event($this->night, '2027-05-01T22:00:00-04:00', '03:30', 'Hall'),
                                ],
                            ],
                        ],
                        [
                            'index' => 2,
                            'date' => '2027-05-02',
                            'day_start' => '2027-05-02T10:00:00-04:00',
                            'day_end' => '2027-05-02T12:29:00-04:00',
                            'rooms' => [
                                'Atelier' => [$this->event($this->workshop, '2027-05-02T10:30:00-04:00', '01:59', 'Atelier')],
                                'Hall' => [$this->event($this->brunch, '2027-05-02T10:00:00-04:00', '01:15', 'Hall')],
                            ],
                        ],
                    ],
                ],
            ],
        ], json_decode($json, true, 32, \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('"title": "Gnome & Archiviste 2027"', $json);
        self::assertStringContainsString('"base_url": "https://example.org/programme"', $json);
        self::assertStringContainsString("\n    \"schedule\": {", $json);
    }

    public function testTheXmlSchedule(): void
    {
        $dungeon = $this->dungeon->id;
        $inquiry = $this->inquiry->id;
        $night = $this->night->id;
        $brunch = $this->brunch->id;
        $workshop = $this->workshop->id;
        [$d, $i, $n, $b, $w] = array_map(crc32(...), [$dungeon, $inquiry, $night, $brunch, $workshop]);

        self::assertSame(<<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <schedule>
              <generator name="phil/convention-bundle"/>
              <version>2027-04-01 v3</version>
              <conference>
                <acronym>GA27</acronym>
                <title>Gnome &amp; Archiviste 2027</title>
                <start>2027-05-01</start>
                <end>2027-05-02</end>
                <days>2</days>
                <timeslot_duration>00:15</timeslot_duration>
                <time_zone_name>America/Toronto</time_zone_name>
                <base_url>https://example.org/programme</base_url>
              </conference>
              <day index="1" date="2027-05-01" start="2027-05-01T09:00:00-04:00" end="2027-05-02T01:30:00-04:00">
                <room name="Bar &amp; café">
                  <event guid="{$dungeon}" id="{$d}">
                    <date>2027-05-01T09:00:00-04:00</date>
                    <start>09:00</start>
                    <duration>04:00</duration>
                    <room>Bar &amp; café</room>
                    <slug>ga27-{$d}</slug>
                    <url></url>
                    <title>Donjon</title>
                    <subtitle></subtitle>
                    <track></track>
                    <type>game</type>
                    <language></language>
                    <abstract></abstract>
                    <description></description>
                    <logo></logo>
                    <persons>
                      <person>Ana</person>
                      <person>Ben</person>
                    </persons>
                    <links/>
                    <attachments/>
                  </event>
                </room>
                <room name="Hall">
                  <event guid="{$inquiry}" id="{$i}">
                    <date>2027-05-01T09:00:00-04:00</date>
                    <start>09:00</start>
                    <duration>04:00</duration>
                    <room>Hall</room>
                    <slug>ga27-{$i}</slug>
                    <url></url>
                    <title>Enquête &lt;à&gt; deux</title>
                    <subtitle></subtitle>
                    <track></track>
                    <type>game</type>
                    <language>fr-CA</language>
                    <abstract></abstract>
                    <description></description>
                    <logo></logo>
                    <persons/>
                    <links/>
                    <attachments/>
                  </event>
                  <event guid="{$night}" id="{$n}">
                    <date>2027-05-01T22:00:00-04:00</date>
                    <start>22:00</start>
                    <duration>03:30</duration>
                    <room>Hall</room>
                    <slug>ga27-{$n}</slug>
                    <url></url>
                    <title>Nuit blanche</title>
                    <subtitle></subtitle>
                    <track></track>
                    <type>game</type>
                    <language></language>
                    <abstract></abstract>
                    <description></description>
                    <logo></logo>
                    <persons/>
                    <links/>
                    <attachments/>
                  </event>
                </room>
              </day>
              <day index="2" date="2027-05-02" start="2027-05-02T10:00:00-04:00" end="2027-05-02T12:29:00-04:00">
                <room name="Atelier">
                  <event guid="{$workshop}" id="{$w}">
                    <date>2027-05-02T10:30:00-04:00</date>
                    <start>10:30</start>
                    <duration>01:59</duration>
                    <room>Atelier</room>
                    <slug>ga27-{$w}</slug>
                    <url></url>
                    <title>Peinture</title>
                    <subtitle></subtitle>
                    <track></track>
                    <type>game</type>
                    <language></language>
                    <abstract></abstract>
                    <description></description>
                    <logo></logo>
                    <persons/>
                    <links/>
                    <attachments/>
                  </event>
                </room>
                <room name="Hall">
                  <event guid="{$brunch}" id="{$b}">
                    <date>2027-05-02T10:00:00-04:00</date>
                    <start>10:00</start>
                    <duration>01:15</duration>
                    <room>Hall</room>
                    <slug>ga27-{$b}</slug>
                    <url></url>
                    <title>Brunch</title>
                    <subtitle></subtitle>
                    <track></track>
                    <type>game</type>
                    <language></language>
                    <abstract></abstract>
                    <description></description>
                    <logo></logo>
                    <persons/>
                    <links/>
                    <attachments/>
                  </event>
                </room>
              </day>
            </schedule>
            XML, new FrabExport($this->store, $this)->xml($this->conference));
    }

    public function testNoGameMasterIsNamedWithoutPublicNames(): void
    {
        $export = new FrabExport($this->store);

        self::assertStringNotContainsString('public_name', $export->json($this->conference));
        self::assertStringNotContainsString('<person>', $export->xml($this->conference));
    }

    public function testAnEmptyProgramme(): void
    {
        $empty = new FrabExport(new InMemoryProgrammeStore());
        $conference = new FrabConference('GA', 'Gnome', new DateTimeZone('UTC'));

        self::assertSame([
            'generator' => ['name' => 'phil/convention-bundle'],
            'schedule' => ['version' => '1', 'conference' => ['acronym' => 'GA', 'title' => 'Gnome', 'start' => '', 'end' => '', 'timeslot_duration' => '00:15', 'time_zone_name' => 'UTC', 'daysCount' => 0, 'rooms' => [], 'days' => []]],
        ], json_decode($empty->json($conference), true, 32, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('base_url', $empty->xml($conference));
        self::assertStringContainsString("<days>0</days>\n", $empty->xml($conference));
        self::assertStringNotContainsString('<day ', $empty->xml($conference));
        self::assertSame('game', $conference->type);
    }

    public function testASessionWhoseRoomOrSlotIsGoneIsLeftOut(): void
    {
        $this->store->removeRoom($this->dungeon->room);
        $this->store->removeSlot($this->night->slot);

        $json = new FrabExport($this->store)->json($this->conference);

        self::assertStringNotContainsString('Bar & café', $json);
        self::assertStringNotContainsString('Nuit blanche', $json);
        self::assertStringContainsString('"day_end": "2027-05-01T13:00:00-04:00"', $json);
        self::assertSame(3, substr_count($json, '"guid"'));
    }

    public function testTheTypeOfTheEvents(): void
    {
        $xml = new FrabExport($this->store)->xml(new FrabConference('GA', 'Gnome', new DateTimeZone('UTC'), type: 'workshop'));

        self::assertSame(5, substr_count($xml, '<type>workshop</type>'));
    }

    /**
     * @param list<string> $persons
     *
     * @return array<string, mixed>
     */
    private function event(Session $session, string $date, string $duration, string $room, string $language = '', array $persons = []): array
    {
        return [
            'guid' => $session->id,
            'id' => crc32($session->id),
            'date' => $date,
            'start' => substr($date, 11, 5),
            'duration' => $duration,
            'room' => $room,
            'slug' => 'ga27-'.crc32($session->id),
            'url' => '',
            'title' => $session->title,
            'subtitle' => '',
            'track' => '',
            'type' => 'game',
            'language' => $language,
            'abstract' => '',
            'description' => '',
            'logo' => '',
            'persons' => array_map(static fn (string $name): array => ['public_name' => $name], $persons),
            'links' => [],
            'attachments' => [],
        ];
    }

    public function testTheConferenceKeepsWhatItIsGiven(): void
    {
        $conference = new FrabConference(' GA-27_b ', ' Gnome ', new DateTimeZone('UTC'));

        self::assertSame(['GA-27_b', 'Gnome', '1', null], [$conference->acronym, $conference->title, $conference->version, $conference->baseUrl]);
        self::assertSame(str_repeat('a', 50), new FrabConference(str_repeat('a', 50), 'Gnome', new DateTimeZone('UTC'))->acronym);
    }

    #[TestWith(['GA 27', 'The acronym of the convention is made of letters, digits, "-" and "_".'])]
    #[TestWith(['GA/27', 'The acronym of the convention is made of letters, digits, "-" and "_".'])]
    #[TestWith(['', 'The acronym of the convention is 1 to 50 characters long.'])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'The acronym of the convention is 1 to 50 characters long.'])]
    public function testTheAcronymIsRefused(string $acronym, string $message): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains($message);

        new FrabConference($acronym, 'Gnome', new DateTimeZone('UTC'));
    }

    public function testTheTitleIsRequired(): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('The title of the convention is 1 to 200 characters long.');

        new FrabConference('GA', ' ', new DateTimeZone('UTC'));
    }
}
