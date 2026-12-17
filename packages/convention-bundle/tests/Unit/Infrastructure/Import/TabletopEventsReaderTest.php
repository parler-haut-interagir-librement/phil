<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure\Import;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ConventionBundle\Application\Import\ImportedProgramme;
use Phil\ConventionBundle\Application\Import\ImportedSession;
use Phil\ConventionBundle\Domain\Exception\InvalidImport;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Infrastructure\Import\TabletopEventsReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(TabletopEventsReader::class)]
final class TabletopEventsReaderTest extends TestCase
{
    private const array EVENT = [
        'id' => 'A1B2',
        'name' => ' Donjon des gnomes ',
        'start_date' => '2027-05-01 13:00:00',
        'duration' => 240,
        'room_name' => 'Hall',
        'space_name' => 'Table 4',
        'spaces_needed' => 2,
        'max_quantity' => 9,
        'price' => 15.5,
        'is_cancelled' => 0,
        'startdaypart_name' => 'Saturday Morning',
    ];

    public function testAnEventBecomesASession(): void
    {
        $programme = $this->reader()->read((string) json_encode(['result' => ['paging' => ['total_items' => 1], 'items' => [self::EVENT]]]));
        $session = $programme->sessions[0];
        $zone = new DateTimeZone('America/Toronto');

        self::assertSame('tabletop.events:', $programme->prefix);
        self::assertSame([], $programme->skipped);
        self::assertSame('tabletop.events:A1B2', $session->source);
        self::assertSame('Donjon des gnomes', $session->title);
        self::assertEquals(new DateTimeImmutable('2027-05-01 09:00', $zone), $session->start);
        self::assertSame('America/Toronto', $session->start->getTimezone()->getName());
        self::assertEquals(new DateTimeImmutable('2027-05-01 13:00', $zone), $session->end);
        self::assertSame(['Hall', 2, 1, 5, null], [$session->room, $session->tables, $session->minSeats, $session->maxSeats, $session->language]);
        self::assertEquals(new Fee(1550, 'CAD'), $session->fee);
        self::assertSame('Saturday Morning', $session->slotName);
    }

    public function testThePageItsResultOrAListOfEventsIsRead(): void
    {
        foreach ([['items' => [self::EVENT]], [self::EVENT], ['result' => [self::EVENT]]] as $document) {
            self::assertCount(1, $this->reader()->read((string) json_encode($document))->sessions);
        }

        self::assertSame([], $this->reader()->read('{"result":{"items":[]}}')->sessions);
        self::assertSame([], $this->reader()->read('[]')->sessions);
    }

    public function testValuesWrittenAsTextAreRead(): void
    {
        $session = $this->only(['id' => 77, 'duration' => '90', 'spaces_needed' => '1', 'max_quantity' => '6', 'price' => '10', 'is_cancelled' => '0']);

        self::assertSame('tabletop.events:77', $session->source);
        self::assertSame(90 * 60, $session->end->getTimestamp() - $session->start->getTimestamp());
        self::assertSame([1, 6], [$session->tables, $session->maxSeats]);
        self::assertEquals(new Fee(1000, 'CAD'), $session->fee);
    }

    public function testTheSpaceStandsForAMissingRoomAndOneTableIsTheDefault(): void
    {
        $session = $this->only(['room_name' => ' ', 'spaces_needed' => null, 'startdaypart_name' => null]);

        self::assertSame('Table 4', $session->room);
        self::assertSame(1, $session->tables);
        self::assertSame(9, $session->maxSeats);
        self::assertNull($session->slotName);
        self::assertNull($this->only(['startdaypart_name' => str_repeat('d', 201)])->slotName);
        self::assertSame(str_repeat('é', 200), $this->only(['startdaypart_name' => str_repeat('é', 200)])->slotName);
        self::assertSame('Saturday', $this->only(['startdaypart_name' => ' Saturday '])->slotName);
        self::assertNull($this->only(['startdaypart_name' => '   '])->slotName);
        self::assertSame('Table 4', $this->only(['room_name' => '', 'space_name' => ' Table 4 '])->room);
    }

    public function testAFreeEventHasNoFee(): void
    {
        foreach ([0, 0.0, '0', null] as $price) {
            self::assertNull($this->only(['price' => $price])->fee);
        }

        self::assertNull(new TabletopEventsReader(new DateTimeZone('UTC'))->read((string) json_encode([['price' => 0] + self::EVENT]))->sessions[0]->fee);
    }

    public function testThePriceIsRoundedToTheMinorUnit(): void
    {
        self::assertEquals(new Fee(1999, 'CAD'), $this->only(['price' => 19.99])->fee);
        self::assertEquals(new Fee(1, 'CAD'), $this->only(['price' => 0.01])->fee);
        self::assertEquals(new Fee(Fee::MAX_MINOR_UNITS, 'CAD'), $this->only(['price' => 1_000_000])->fee);
    }

    public function testThePriceInACurrencyWithoutDecimals(): void
    {
        $programme = new TabletopEventsReader(new DateTimeZone('Asia/Tokyo'), 'JPY', 0)->read((string) json_encode([['price' => 1500] + self::EVENT]));

        self::assertEquals(new Fee(1500, 'JPY'), $programme->sessions[0]->fee);
    }

    public function testTheTicketsAreSharedBetweenTheTablesRoundedUp(): void
    {
        self::assertSame(3, $this->only(['spaces_needed' => 3, 'max_quantity' => 9])->maxSeats);
        self::assertSame(4, $this->only(['spaces_needed' => 3, 'max_quantity' => 10])->maxSeats);
        self::assertSame(100, $this->only(['spaces_needed' => 1, 'max_quantity' => 100])->maxSeats);
        self::assertSame(1, $this->only(['spaces_needed' => 1, 'max_quantity' => 1])->maxSeats);
        self::assertSame(500, $this->only(['spaces_needed' => 500, 'max_quantity' => 500])->tables);
        self::assertSame(1440 * 60, ($s = $this->only(['duration' => 1440]))->end->getTimestamp() - $s->start->getTimestamp());
        self::assertSame(60, ($s = $this->only(['duration' => 1]))->end->getTimestamp() - $s->start->getTimestamp());
        self::assertSame(200, mb_strlen($this->only(['name' => str_repeat('é', 200), 'room_name' => str_repeat('é', 200)])->title));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function leftOut(): iterable
    {
        yield 'cancelled' => [['is_cancelled' => 1], 'The event is cancelled.'];
        yield 'cancelled as text' => [['is_cancelled' => '1'], 'The event is cancelled.'];
        yield 'cancelled as a flag' => [['is_cancelled' => true], 'The event is cancelled.'];
        yield 'no name' => [['name' => '  '], 'The event has no name of 1 to 200 characters.'];
        yield 'no name at all' => [['name' => null], 'The event has no name of 1 to 200 characters.'];
        yield 'a name too long' => [['name' => str_repeat('n', 201)], 'The event has no name of 1 to 200 characters.'];
        yield 'not scheduled' => [['start_date' => null], 'The event is not scheduled, or lasts more than a day.'];
        yield 'an impossible date' => [['start_date' => '2027-02-30 13:00:00'], 'The event is not scheduled, or lasts more than a day.'];
        yield 'a date of another form' => [['start_date' => '2027-05-01T13:00:00Z'], 'The event is not scheduled, or lasts more than a day.'];
        yield 'no duration' => [['duration' => null], 'The event is not scheduled, or lasts more than a day.'];
        yield 'a duration of nothing' => [['duration' => 0], 'The event is not scheduled, or lasts more than a day.'];
        yield 'more than a day' => [['duration' => 1441], 'The event is not scheduled, or lasts more than a day.'];
        yield 'a duration of text' => [['duration' => '1h'], 'The event is not scheduled, or lasts more than a day.'];
        yield 'a duration of a fraction' => [['duration' => 1.5], 'The event is not scheduled, or lasts more than a day.'];
        yield 'a duration after other text' => [['duration' => 'a90'], 'The event is not scheduled, or lasts more than a day.'];
        yield 'a duration and a new line' => [['duration' => "90\n"], 'The event is not scheduled, or lasts more than a day.'];
        yield 'no room but spaces' => [['room_name' => null, 'space_name' => '   '], 'The event has no room.'];
        yield 'no room' => [['room_name' => null, 'space_name' => ''], 'The event has no room.'];
        yield 'a room too long' => [['room_name' => str_repeat('r', 201)], 'The event has no room.'];
        yield 'a quantity after a space' => [['max_quantity' => ' 6'], 'The event sells no ticket, or needs no table.'];
        yield 'no ticket' => [['max_quantity' => 0], 'The event sells no ticket, or needs no table.'];
        yield 'no quantity' => [['max_quantity' => null], 'The event sells no ticket, or needs no table.'];
        yield 'no table' => [['spaces_needed' => 0], 'The event sells no ticket, or needs no table.'];
        yield 'too many tables' => [['spaces_needed' => 501, 'max_quantity' => 501], 'The event sells no ticket, or needs no table.'];
        yield 'too many seats' => [['spaces_needed' => 1, 'max_quantity' => 101], 'A table of the event would seat more than 100 players.'];
        yield 'a price of text' => [['price' => 'free'], 'The price of the event is not a number.'];
        yield 'a price too small' => [['price' => 0.004], 'The price of the event is out of bounds.'];
        yield 'a price too high' => [['price' => 1_000_000.01], 'The price of the event is out of bounds.'];
        yield 'a negative price' => [['price' => -5], 'The price of the event is out of bounds.'];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('leftOut')]
    public function testAnEventIsLeftOutWithItsReason(array $change, string $reason): void
    {
        $programme = $this->reader()->read((string) json_encode([$change + self::EVENT]));

        self::assertSame([], $programme->sessions);
        self::assertSame(['tabletop.events:A1B2' => $reason], $programme->skipped);
    }

    public function testAPaidEventIsLeftOutWithoutACurrency(): void
    {
        $programme = new TabletopEventsReader(new DateTimeZone('UTC'))->read((string) json_encode([self::EVENT]));

        self::assertSame(['tabletop.events:A1B2' => 'The event is paid, and no currency was given.'], $programme->skipped);
    }

    public function testAPaidEventIsLeftOutInACurrencyThatIsNone(): void
    {
        $programme = new TabletopEventsReader(new DateTimeZone('UTC'), 'cad')->read((string) json_encode([self::EVENT]));

        self::assertSame(['tabletop.events:A1B2' => 'The currency of a fee is an ISO 4217 code, such as "CAD".'], $programme->skipped);
    }

    public function testAnEventWithoutAnIdentifierOrReadTwiceIsLeftOutByPosition(): void
    {
        $programme = $this->reader()->read((string) json_encode([
            self::EVENT,
            ['id' => ''] + self::EVENT,
            ['id' => null] + self::EVENT,
            'event',
            self::EVENT,
            ['id' => str_repeat('i', 65)] + self::EVENT,
            ['id' => str_repeat('i', 64), 'is_cancelled' => 1] + self::EVENT,
        ]));

        self::assertCount(1, $programme->sessions);
        self::assertSame([
            '#1' => 'An event without an identifier, or with one already read.',
            '#2' => 'An event without an identifier, or with one already read.',
            '#3' => 'An event without an identifier, or with one already read.',
            '#4' => 'An event without an identifier, or with one already read.',
            '#5' => 'An event without an identifier, or with one already read.',
            'tabletop.events:'.str_repeat('i', 64) => 'The event is cancelled.',
        ], $programme->skipped);
    }

    #[TestWith(['', 'the document is not JSON.'])]
    #[TestWith(['{"result":', 'the document is not JSON.'])]
    #[TestWith(['"events"', 'the document is neither a page of events nor a list of them.'])]
    #[TestWith(['{"result":{"items":{"a":1}}}', 'the document is neither a page of events nor a list of them.'])]
    #[TestWith(['{"result":"none"}', 'the document is neither a page of events nor a list of them.'])]
    #[TestWith(['{"error":{"code":404}}', 'the document is neither a page of events nor a list of them.'])]
    #[TestWith(['[[[[[[[[[[[[[[[[[1]]]]]]]]]]]]]]]]]', 'the document is not JSON.'])]
    public function testADocumentIsRefusedWhole(string $json, string $reason): void
    {
        $this->expectException(InvalidImport::class);
        $this->expectExceptionMessageIsOrContains('The programme cannot be imported: '.$reason);

        $this->reader()->read($json);
    }

    public function testTheDocumentIsBounded(): void
    {
        $this->assertRefused(str_repeat(' ', TabletopEventsReader::MAX_BYTES + 1), 'the document is larger than 8 MiB.');
        $this->assertRefused((string) json_encode(array_fill(0, TabletopEventsReader::MAX_EVENTS + 1, 1)), 'the document has more than 5,000 events.');
        self::assertCount(TabletopEventsReader::MAX_EVENTS, $this->reader()->read((string) json_encode(array_fill(0, TabletopEventsReader::MAX_EVENTS, 1)))->skipped);
        self::assertInstanceOf(ImportedProgramme::class, $this->reader()->read(str_pad('[]', TabletopEventsReader::MAX_BYTES)));
        self::assertCount(1, $this->reader()->read('[[[[[[[[[[[[[[[1]]]]]]]]]]]]]]]')->skipped);
    }

    private function assertRefused(string $json, string $reason): void
    {
        try {
            $this->reader()->read($json);
            self::fail('Refused: '.$reason);
        } catch (InvalidImport $invalidImport) {
            self::assertSame('The programme cannot be imported: '.$reason, $invalidImport->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $change
     */
    private function only(array $change): ImportedSession
    {
        $programme = $this->reader()->read((string) json_encode([$change + self::EVENT]));
        self::assertSame([], $programme->skipped);

        return $programme->sessions[0];
    }

    private function reader(): TabletopEventsReader
    {
        return new TabletopEventsReader(new DateTimeZone('America/Toronto'), 'CAD');
    }
}
