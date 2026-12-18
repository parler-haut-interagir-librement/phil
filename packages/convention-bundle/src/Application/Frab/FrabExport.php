<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application\Frab;

use DateTimeImmutable;
use Dom\Element;
use Dom\XMLDocument;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Contract\PublicNames;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;

/**
 * The programme as a frab schedule, the format of the Chaos Computer Club's scheduling tool that schedule apps,
 * Engelsystem and C3VOC read: `schedule.xml` or its JSON form of the C3VOC schema. It is the bundle's only export;
 * phil/schedule-app, phil/shifts and phil/digital-signage read it.
 *
 * Its days begin at midnight in the convention's time zone; each holds the rooms in use that day, by name, and their
 * sessions, by start. A session's game masters are listed by the name `PublicNames` gives them, none without it: the
 * seats, the players and the fees are never published.
 */
final readonly class FrabExport
{
    public const string GENERATOR = 'phil/convention-bundle';

    public function __construct(
        private ProgrammeStore $store,
        private ?PublicNames $names = null,
    ) {
    }

    public function xml(FrabConference $conference): string
    {
        $days = $this->days($conference);
        $document = XMLDocument::createEmpty();
        $document->formatOutput = true;

        $schedule = $document->createElement('schedule');
        $document->appendChild($schedule);
        $generator = $this->append($document, $schedule, 'generator');
        $generator->setAttribute('name', self::GENERATOR);
        $this->append($document, $schedule, 'version', $conference->version);
        $head = $this->append($document, $schedule, 'conference');

        foreach ($this->conference($conference, $days) as $name => $value) {
            $this->append($document, $head, $name, (string) $value);
        }

        foreach ($days as $index => $day) {
            $element = $this->append($document, $schedule, 'day');
            $element->setAttribute('index', (string) ($index + 1));
            $element->setAttribute('date', $day['date']);
            $element->setAttribute('start', $day['start']);
            $element->setAttribute('end', $day['end']);

            foreach ($day['rooms'] as $room => $events) {
                $roomElement = $this->append($document, $element, 'room');
                $roomElement->setAttribute('name', $room);

                foreach ($events as $event) {
                    $eventElement = $this->append($document, $roomElement, 'event');
                    $eventElement->setAttribute('guid', $event['guid']);
                    $eventElement->setAttribute('id', (string) $event['id']);

                    foreach (['date', 'start', 'duration', 'room', 'slug', 'url', 'title', 'subtitle', 'track', 'type', 'language', 'abstract', 'description', 'logo'] as $field) {
                        $this->append($document, $eventElement, $field, $event[$field]);
                    }

                    $persons = $this->append($document, $eventElement, 'persons');

                    foreach ($event['persons'] as $person) {
                        $this->append($document, $persons, 'person', $person['public_name']);
                    }

                    $this->append($document, $eventElement, 'links');
                    $this->append($document, $eventElement, 'attachments');
                }
            }
        }

        // False only for a node of another document: this one made every node it holds.
        return (string) $document->saveXml();
    }

    public function json(FrabConference $conference): string
    {
        $days = $this->days($conference);
        $rooms = [];

        foreach ($days as $day) {
            foreach (array_keys($day['rooms']) as $room) {
                $rooms[$room] = ['name' => $room];
            }
        }

        ksort($rooms, \SORT_STRING);
        $schedule = ['version' => $conference->version];

        if (null !== $conference->baseUrl) {
            $schedule['base_url'] = $conference->baseUrl;
        }

        $head = $this->conference($conference, $days);
        // The JSON form counts the days under another name, and keeps `days` for their list.
        $head['daysCount'] = $head['days'];
        unset($head['days']);
        $schedule['conference'] = $head + [
            'rooms' => array_values($rooms),
            'days' => array_map(static fn (array $day, int $index): array => [
                'index' => $index + 1,
                'date' => $day['date'],
                'day_start' => $day['start'],
                'day_end' => $day['end'],
                'rooms' => $day['rooms'],
            ], $days, array_keys($days)),
        ];

        return json_encode(['generator' => ['name' => self::GENERATOR], 'schedule' => $schedule], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRETTY_PRINT);
    }

    /**
     * @param list<array{date: string, start: string, end: string, rooms: array<string, list<array<string, mixed>>>}> $days
     *
     * @return array<string, int|string>
     */
    private function conference(FrabConference $conference, array $days): array
    {
        $head = [
            'acronym' => $conference->acronym,
            'title' => $conference->title,
            'start' => [] === $days ? '' : $days[0]['date'],
            'end' => [] === $days ? '' : array_last($days)['date'],
            'days' => \count($days),
            'timeslot_duration' => '00:15',
            'time_zone_name' => $conference->timezone->getName(),
        ];

        if (null !== $conference->baseUrl) {
            $head['base_url'] = $conference->baseUrl;
        }

        return $head;
    }

    /**
     * The sessions by day, room and start.
     *
     * @return list<array{date: string, start: string, end: string, rooms: array<string, list<array{guid: string, id: int, date: string, start: string, duration: string, room: string, slug: string, url: string, title: string, subtitle: string, track: string, type: string, language: string, abstract: string, description: string, logo: string, persons: list<array{public_name: string}>, links: list<never>, attachments: list<never>}>>}>
     */
    private function days(FrabConference $conference): array
    {
        $rooms = [];
        $slots = [];

        foreach ($this->store->rooms() as $room) {
            $rooms[$room->id] = $room;
        }

        foreach ($this->store->slots() as $slot) {
            $slots[$slot->id] = $slot;
        }

        $sessions = array_filter($this->store->sessions(), static fn (Session $session): bool => isset($rooms[$session->room], $slots[$session->slot]));
        usort($sessions, static fn (Session $a, Session $b): int => [$slots[$a->slot]->interval->from, $rooms[$a->room]->name, $a->title, $a->id] <=> [$slots[$b->slot]->interval->from, $rooms[$b->room]->name, $b->title, $b->id]);
        $days = [];

        foreach ($sessions as $session) {
            $slot = $slots[$session->slot];
            $start = $slot->interval->start->setTimezone($conference->timezone);
            $end = $slot->interval->end->setTimezone($conference->timezone);
            $date = $start->format('Y-m-d');
            $days[$date] ??= ['date' => $date, 'start' => $start->format(\DATE_ATOM), 'end' => $end->format(\DATE_ATOM), 'rooms' => []];
            $days[$date]['end'] = max(new DateTimeImmutable($days[$date]['end']), $end)->format(\DATE_ATOM);
            $room = $rooms[$session->room]->name;
            $days[$date]['rooms'][$room][] = $this->event($conference, $session, $slot, $rooms[$session->room], $start);
        }

        return array_values(array_map(static function (array $day): array {
            ksort($day['rooms'], \SORT_STRING);

            return $day;
        }, $days));
    }

    /**
     * @return array{guid: string, id: int, date: string, start: string, duration: string, room: string, slug: string, url: string, title: string, subtitle: string, track: string, type: string, language: string, abstract: string, description: string, logo: string, persons: list<array{public_name: string}>, links: list<never>, attachments: list<never>}
     */
    private function event(FrabConference $conference, Session $session, Slot $slot, Room $room, DateTimeImmutable $start): array
    {
        $minutes = intdiv($slot->interval->until - $slot->interval->from, 60);
        // frab numbers its events; the session's UUID, hashed, keeps the number the same from one export to the next.
        $id = crc32($session->id);

        return [
            'guid' => $session->id,
            'id' => $id,
            'date' => $start->format(\DATE_ATOM),
            'start' => $start->format('H:i'),
            'duration' => \sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60),
            'room' => $room->name,
            'slug' => strtolower($conference->acronym).'-'.$id,
            'url' => '',
            'title' => $session->title,
            'subtitle' => '',
            'track' => '',
            'type' => $conference->type,
            'language' => $session->language ?? '',
            'abstract' => '',
            'description' => '',
            'logo' => '',
            'persons' => $this->gameMasters($session),
            'links' => [],
            'attachments' => [],
        ];
    }

    /**
     * @return list<array{public_name: string}>
     */
    private function gameMasters(Session $session): array
    {
        if (!$this->names instanceof PublicNames) {
            return [];
        }

        $masters = array_filter($this->store->signUpsOf($session->id), static fn (SignUp $signUp): bool => Role::GameMaster === $signUp->role);
        usort($masters, static fn (SignUp $a, SignUp $b): int => $a->table <=> $b->table);
        $persons = [];

        foreach ($masters as $master) {
            $name = $this->names->publicName($master->person);

            if (null !== $name && '' !== trim($name)) {
                $persons[] = ['public_name' => trim($name)];
            }
        }

        return $persons;
    }

    private function append(XMLDocument $document, Element $parent, string $name, ?string $text = null): Element
    {
        $element = $document->createElement($name);

        if (null !== $text) {
            $element->appendChild($document->createTextNode($text));
        }

        $parent->appendChild($element);

        return $element;
    }
}
