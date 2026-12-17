<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Import;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Phil\ConventionBundle\Application\Import\ImportedProgramme;
use Phil\ConventionBundle\Application\Import\ImportedSession;
use Phil\ConventionBundle\Domain\Exception\InvalidImport;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;

/**
 * Reads the events of a convention as the API of Tabletop.Events gives them (https://tabletop.events/developer/): a
 * page `{"result": {"items": [...]}}`, its `result`, or the items of several pages put in one list. The application
 * fetches the pages itself, within the platform's terms and its rate of one request a second; the reader makes no
 * request.
 *
 * An event becomes a session: its `name`, its `start_date` in UTC and its `duration` in minutes, its `room_name` or
 * else its `space_name`, its `spaces_needed` as tables, its `max_quantity` of tickets shared between them, and its
 * `price` in the currency given. An event cancelled, not scheduled, without tickets or out of bounds is left out with
 * its reason; a document that is not such a list is refused whole with `InvalidImport`.
 */
final readonly class TabletopEventsReader
{
    public const string PREFIX = 'tabletop.events:';

    public const int MAX_BYTES = 8 * 1024 * 1024;

    public const int MAX_EVENTS = 5000;

    /** A convention's event lasts a day at most. */
    public const int MAX_MINUTES = 1440;

    /** The nesting of JSON values read: an event needs four levels. */
    private const int MAX_DEPTH = 16;

    private const int MAX_ID = 64;

    /**
     * @param DateTimeZone $timezone       the convention's, in which its slots are written
     * @param string|null  $currency       the ISO 4217 code of the prices; a paid event is left out without it
     * @param int          $fractionDigits the decimals of that currency: 2 for CAD, 0 for JPY
     */
    public function __construct(
        private DateTimeZone $timezone,
        private ?string $currency = null,
        private int $fractionDigits = 2,
    ) {
    }

    /**
     * @throws InvalidImport
     */
    public function read(string $json): ImportedProgramme
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidImport::because('the document is larger than 8 MiB.');
        }

        try {
            $document = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidImport::because('the document is not JSON.');
        }

        $items = $this->items($document);

        if (\count($items) > self::MAX_EVENTS) {
            throw InvalidImport::because('the document has more than 5,000 events.');
        }

        $sessions = [];
        $skipped = [];
        $seen = [];

        foreach ($items as $position => $item) {
            $id = \is_array($item) ? $this->scalar($item['id'] ?? null) : null;

            if (!\is_array($item) || null === $id || '' === $id || \strlen($id) > self::MAX_ID || isset($seen[$id])) {
                $skipped['#'.$position] = 'An event without an identifier, or with one already read.';

                continue;
            }

            $seen[$id] = $position;
            $session = $this->session(self::PREFIX.$id, $item);

            if (\is_string($session)) {
                $skipped[self::PREFIX.$id] = $session;
            } else {
                $sessions[] = $session;
            }
        }

        return new ImportedProgramme(self::PREFIX, $sessions, $skipped);
    }

    /**
     * @return list<mixed>
     */
    private function items(mixed $document): array
    {
        if (\is_array($document) && \is_array($document['result'] ?? null)) {
            $document = $document['result'];
        }

        if (\is_array($document) && \array_key_exists('items', $document)) {
            $document = $document['items'];
        }

        if (!\is_array($document) || !array_is_list($document)) {
            throw InvalidImport::because('the document is neither a page of events nor a list of them.');
        }

        return $document;
    }

    /**
     * @param array<array-key, mixed> $event
     *
     * @return ImportedSession|string the session, or why the event is left out
     */
    private function session(string $source, array $event): ImportedSession|string
    {
        if ($this->truthy($event['is_cancelled'] ?? null)) {
            return 'The event is cancelled.';
        }

        $title = trim($this->scalar($event['name'] ?? null) ?? '');

        if ('' === $title || mb_strlen($title) > 200) {
            return 'The event has no name of 1 to 200 characters.';
        }

        $start = $this->start($event['start_date'] ?? null);
        $minutes = $this->integer($event['duration'] ?? null);

        if (!$start instanceof DateTimeImmutable || null === $minutes || $minutes < 1 || $minutes > self::MAX_MINUTES) {
            return 'The event is not scheduled, or lasts more than a day.';
        }

        $room = trim($this->scalar($event['room_name'] ?? null) ?? '');
        $room = '' === $room ? trim($this->scalar($event['space_name'] ?? null) ?? '') : $room;

        if ('' === $room || mb_strlen($room) > 200) {
            return 'The event has no room.';
        }

        $tables = $this->integer($event['spaces_needed'] ?? null) ?? 1;
        $tickets = $this->integer($event['max_quantity'] ?? null);

        if ($tables < 1 || $tables > Room::MAX_TABLES || null === $tickets || $tickets < 1) {
            return 'The event sells no ticket, or needs no table.';
        }

        $seats = intdiv($tickets + $tables - 1, $tables);

        if ($seats > Session::MAX_SEATS) {
            return 'A table of the event would seat more than 100 players.';
        }

        $fee = $this->fee($event['price'] ?? null);

        if (\is_string($fee)) {
            return $fee;
        }

        $daypart = trim($this->scalar($event['startdaypart_name'] ?? null) ?? '');

        return new ImportedSession(
            $source,
            $title,
            $start,
            $start->add(new DateInterval('PT'.$minutes.'M')),
            $room,
            $tables,
            1,
            $seats,
            null,
            $fee,
            '' === $daypart || mb_strlen($daypart) > 200 ? null : $daypart,
        );
    }

    private function start(mixed $value): ?DateTimeImmutable
    {
        $text = $this->scalar($value);

        if (null === $text) {
            return null;
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text, new DateTimeZone('UTC'));

        // createFromFormat() rolls an impossible date over; the date read back must be the one written.
        if (false === $start || $start->format('Y-m-d H:i:s') !== $text) {
            return null;
        }

        return $start->setTimezone($this->timezone);
    }

    private function fee(mixed $price): Fee|string|null
    {
        $price = \is_string($price) && is_numeric($price) ? (float) $price : $price;

        if (null === $price || 0 === $price || 0.0 === $price) {
            return null;
        }

        if (!\is_int($price) && !\is_float($price)) {
            return 'The price of the event is not a number.';
        }

        if (null === $this->currency) {
            return 'The event is paid, and no currency was given.';
        }

        $minorUnits = round($price * 10 ** $this->fractionDigits);

        if ($minorUnits < 1 || $minorUnits > Fee::MAX_MINOR_UNITS) {
            return 'The price of the event is out of bounds.';
        }

        try {
            return new Fee((int) $minorUnits, $this->currency);
        } catch (InvalidProgramme $invalidProgramme) {
            return $invalidProgramme->getMessage();
        }
    }

    /**
     * The platform writes its numbers and flags as numbers or as text.
     */
    private function scalar(mixed $value): ?string
    {
        return match (true) {
            \is_string($value) => $value,
            \is_int($value) => (string) $value,
            default => null,
        };
    }

    private function integer(mixed $value): ?int
    {
        $text = $this->scalar($value);

        return null !== $text && 1 === preg_match('/^-?\d{1,9}$/D', $text) ? (int) $text : null;
    }

    private function truthy(mixed $value): bool
    {
        return true === $value || 1 === $value || '1' === $value;
    }
}
