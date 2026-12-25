<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Frab;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMDocumentType;
use DOMElement;
use Exception;
use JsonException;
use Phil\DigitalSignage\Exception\InvalidProgramme;
use Phil\DigitalSignage\Programme\Programme;
use Phil\DigitalSignage\Programme\Talk;
use Phil\DigitalSignage\Text;

/**
 * Reads the schedule an event programme exports in the frab format, as `schedule.xml` or `schedule.json` (the C3VOC
 * schema): the conference's title and time zone, its rooms, and each event's room, start, duration, title and persons.
 *
 * A schedule comes from another system: it is read within bounds and refused whole, with InvalidProgramme, when a
 * required value is missing or out of bounds. An XML schedule with a document type is refused before it is parsed, so
 * that no entity is ever declared, expanded or fetched.
 */
final class FrabReader
{
    public const int MAX_BYTES = 8 * 1024 * 1024;

    public const int MAX_TALKS = 5000;

    public const int MAX_ROOMS = 200;

    public const int MAX_SPEAKERS = 50;

    public const int MAX_MINUTES = 1440;

    /** The nesting of JSON values read: a schedule needs ten levels. */
    private const int MAX_DEPTH = 32;

    private const int MAX_ID = 100;

    private const int MAX_TITLE = 500;

    private const int MAX_NAME = 200;

    /** @var list<string> */
    private array $rooms = [];

    /** @var array<string, string> */
    private array $ids = [];

    /** @var list<Talk> */
    private array $talks = [];

    /**
     * Reads either form, told apart by the first character that is not white space.
     *
     * @throws InvalidProgramme
     */
    public function read(string $document): Programme
    {
        return str_starts_with(ltrim($document), '{') ? $this->readJson($document) : $this->readXml($document);
    }

    /**
     * @throws InvalidProgramme
     */
    public function readXml(string $xml): Programme
    {
        $this->assertSize($xml);

        if (1 === preg_match('/<!(DOCTYPE|ENTITY)/i', $xml)) {
            throw InvalidProgramme::because('a document type or an entity is never read.');
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);

        if ('' !== $xml) {
            $document->loadXML($xml, \LIBXML_NONET);
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        // Checked again on the tree: a document in UTF-16 or UTF-32 hides its declaration from the search above.
        if ($document->doctype instanceof DOMDocumentType) {
            throw InvalidProgramme::because('a document type or an entity is never read.');
        }

        $schedule = $document->documentElement;

        if (!$schedule instanceof DOMElement || 'schedule' !== $schedule->tagName) {
            throw InvalidProgramme::because('it is not an XML document whose root is <schedule>.');
        }

        $this->reset();
        $conference = $this->child($schedule, 'conference');
        $title = $conference instanceof DOMElement ? $this->text($conference, 'title') : '';
        $timeZone = $conference instanceof DOMElement ? $this->text($conference, 'time_zone_name') : '';

        foreach ($this->children($schedule, 'day') as $day) {
            foreach ($this->children($day, 'room') as $room) {
                $roomName = $this->room($room->getAttribute('name'), true);

                foreach ($this->children($room, 'event') as $event) {
                    $persons = [];
                    $personList = $this->child($event, 'persons');

                    foreach ($personList instanceof DOMElement ? $this->children($personList, 'person') : [] as $person) {
                        $persons[] = $person->textContent;
                    }

                    $this->talk([
                        'guid' => $event->getAttribute('guid'),
                        'id' => $event->getAttribute('id'),
                        'date' => $this->text($event, 'date'),
                        'duration' => $this->text($event, 'duration'),
                        'room' => $this->text($event, 'room'),
                        'title' => $this->text($event, 'title'),
                        'subtitle' => $this->text($event, 'subtitle'),
                        'track' => $this->text($event, 'track'),
                        'type' => $this->text($event, 'type'),
                        'language' => $this->text($event, 'language'),
                    ], $persons, $roomName);
                }
            }
        }

        return $this->programme($title, $timeZone);
    }

    /**
     * @throws InvalidProgramme
     */
    public function readJson(string $json): Programme
    {
        $this->assertSize($json);

        try {
            $document = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidProgramme::because('it is not JSON.');
        }

        $conference = $this->object($this->object($document, 'the document')['schedule'] ?? null, 'schedule')['conference'] ?? null;
        $conference = $this->object($conference, 'schedule.conference');
        $this->reset();

        foreach ($this->list($conference['rooms'] ?? [], 'conference.rooms') as $room) {
            $this->room($this->scalar($this->object($room, 'a room')['name'] ?? null, 'a room name'), true);
        }

        foreach ($this->list($conference['days'] ?? [], 'conference.days') as $day) {
            foreach ($this->object($this->object($day, 'a day')['rooms'] ?? [], 'the rooms of a day') as $roomName => $events) {
                $roomName = $this->room((string) $roomName, true);

                foreach ($this->list($events, 'the events of a room') as $event) {
                    $event = $this->object($event, 'an event');
                    $persons = [];

                    foreach ($this->list($event['persons'] ?? [], 'the persons of an event') as $person) {
                        $persons[] = \is_array($person)
                            ? $this->scalar($person['public_name'] ?? $person['name'] ?? null, 'a person name')
                            : $this->scalar($person, 'a person name');
                    }

                    $fields = [];

                    foreach (['guid', 'id', 'date', 'duration', 'room', 'title', 'subtitle', 'track', 'type', 'language'] as $key) {
                        $fields[$key] = $this->scalar($event[$key] ?? null, 'the '.$key.' of an event');
                    }

                    $this->talk($fields, $persons, $roomName);
                }
            }
        }

        return $this->programme(
            $this->scalar($conference['title'] ?? null, 'conference.title'),
            $this->scalar($conference['time_zone_name'] ?? null, 'conference.time_zone_name'),
        );
    }

    private function reset(): void
    {
        $this->rooms = [];
        $this->ids = [];
        $this->talks = [];
    }

    private function assertSize(string $document): void
    {
        if (\strlen($document) > self::MAX_BYTES) {
            throw InvalidProgramme::because('it is larger than 8 MiB.');
        }
    }

    private function room(string $name, bool $mayBeEmpty): string
    {
        $room = $this->line($name, self::MAX_NAME, 'a room name');

        if ('' === $room) {
            if ($mayBeEmpty) {
                return '';
            }

            throw InvalidProgramme::because('an event has no room.');
        }

        if (!\in_array($room, $this->rooms, true)) {
            if (\count($this->rooms) >= self::MAX_ROOMS) {
                throw InvalidProgramme::because('it has more than 200 rooms.');
            }

            $this->rooms[] = $room;
        }

        return $room;
    }

    /**
     * @param array<string, string> $fields
     * @param list<string>          $persons
     */
    private function talk(array $fields, array $persons, string $enclosingRoom): void
    {
        if (\count($this->talks) >= self::MAX_TALKS) {
            throw InvalidProgramme::because('it has more than 5,000 events.');
        }

        $id = $this->line('' !== $fields['guid'] ? $fields['guid'] : $fields['id'], self::MAX_ID, 'an event identifier');

        if ('' === $id) {
            throw InvalidProgramme::because('an event has neither a guid nor an id.');
        }

        if (isset($this->ids[$id])) {
            throw InvalidProgramme::because('the event '.$id.' appears twice.');
        }

        $title = $this->line($fields['title'], self::MAX_TITLE, 'an event title');

        if ('' === $title) {
            throw InvalidProgramme::because('the event '.$id.' has no title.');
        }

        if (\count($persons) > self::MAX_SPEAKERS) {
            throw InvalidProgramme::because('the event '.$id.' has more than 50 persons.');
        }

        $speakers = [];

        foreach ($persons as $person) {
            $speaker = $this->line($person, self::MAX_NAME, 'a person name');

            if ('' !== $speaker) {
                $speakers[] = $speaker;
            }
        }

        $startsAt = $this->instant($fields['date'], $id);
        $room = '' !== trim($fields['room']) ? $fields['room'] : $enclosingRoom;
        $this->ids[$id] = $id;
        $this->talks[] = new Talk(
            $id,
            $title,
            $this->room($room, false),
            $startsAt,
            $this->endsAt($startsAt, $fields['duration'], $id),
            $this->line($fields['subtitle'], self::MAX_TITLE, 'an event subtitle'),
            $this->line($fields['track'], self::MAX_NAME, 'an event track'),
            $this->line($fields['type'], self::MAX_NAME, 'an event type'),
            $this->line($fields['language'], self::MAX_NAME, 'an event language'),
            $speakers,
        );
    }

    private function programme(string $title, string $timeZone): Programme
    {
        $zone = new DateTimeZone('UTC');

        if ('' !== $timeZone) {
            try {
                $zone = new DateTimeZone($timeZone);
            } catch (Exception) {
                throw InvalidProgramme::because('its time zone is not a time zone name.');
            }
        }

        return new Programme($this->line($title, self::MAX_TITLE, 'the conference title'), $zone, $this->rooms, $this->talks);
    }

    private function instant(string $date, string $id): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', trim($date));

        // createFromFormat() rolls an impossible date over to the next month; the date read back must be the one written.
        if (false === $instant || $instant->format('Y-m-d\TH:i:s') !== substr(trim($date), 0, 19)) {
            throw InvalidProgramme::because('the event '.$id.' has no date with its offset, such as 2026-07-04T10:00:00-04:00.');
        }

        return $instant;
    }

    private function endsAt(DateTimeImmutable $startsAt, string $duration, string $id): DateTimeImmutable
    {
        if (1 !== preg_match('/^(\d{1,2}):([0-5]\d)(?::[0-5]\d)?$/', trim($duration), $match)) {
            throw InvalidProgramme::because('the event '.$id.' has no duration such as 00:45.');
        }

        $endsAt = $startsAt->add(new DateInterval(\sprintf('PT%sH%sM', $match[1], $match[2])));

        if ($endsAt->getTimestamp() - $startsAt->getTimestamp() > self::MAX_MINUTES * 60) {
            throw InvalidProgramme::because('the event '.$id.' lasts more than 24 hours.');
        }

        return $endsAt;
    }

    private function line(string $text, int $maxLength, string $what): string
    {
        return Text::line($text, $maxLength) ?? throw InvalidProgramme::because($what.' is not UTF-8 text of '.$maxLength.' characters at most.');
    }

    private function child(DOMElement $parent, string $name): ?DOMElement
    {
        return $this->children($parent, $name)[0] ?? null;
    }

    /**
     * @return list<DOMElement>
     */
    private function children(DOMElement $parent, string $name): array
    {
        $children = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $name === $node->tagName) {
                $children[] = $node;
            }
        }

        return $children;
    }

    private function text(DOMElement $parent, string $name): string
    {
        return $this->child($parent, $name)->textContent ?? '';
    }

    /**
     * @return array<array-key, mixed>
     */
    private function object(mixed $value, string $what): array
    {
        return \is_array($value) && ([] === $value || !array_is_list($value)) ? $value : throw InvalidProgramme::because($what.' is not an object.');
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $what): array
    {
        return \is_array($value) && array_is_list($value) ? $value : throw InvalidProgramme::because($what.' is not a list.');
    }

    private function scalar(mixed $value, string $what): string
    {
        return match (true) {
            null === $value => '',
            \is_string($value) => $value,
            \is_int($value) => (string) $value,
            default => throw InvalidProgramme::because($what.' is not a string.'),
        };
    }
}
