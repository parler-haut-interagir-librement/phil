<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application\Import;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ConventionBundle\Application\Import\ImportedProgramme;
use Phil\ConventionBundle\Application\Import\ImportedSession;
use Phil\ConventionBundle\Application\Import\ImportReport;
use Phil\ConventionBundle\Application\Import\ProgrammeImport;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ProgrammeImport::class)]
#[CoversClass(ImportedProgramme::class)]
#[CoversClass(ImportedSession::class)]
#[CoversClass(ImportReport::class)]
final class ProgrammeImportTest extends TestCase
{
    private InMemoryProgrammeStore $store;

    private Programme $programme;

    private ProgrammeImport $import;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryProgrammeStore();
        $this->programme = new Programme($this->store, new MockClock('2027-04-01 12:00:00', 'UTC'));
        $this->import = new ProgrammeImport($this->programme, $this->store);
    }

    public function testNewSessionsAreScheduledInRoomsAndSlotsMadeForThem(): void
    {
        $report = $this->import->import($this->imported([
            $this->session('1', 'Donjon', '09:00', '13:00', 'Hall', tables: 2, maxSeats: 5, fee: new Fee(1500, 'CAD'), slotName: 'Samedi matin'),
            $this->session('2', 'Enquête', '09:00', '13:00', 'Hall', language: 'fr'),
            $this->session('3', 'Course', '14:00', '16:30', ' Bar '),
        ], ['tabletop.events:4' => 'The event is cancelled.']));

        self::assertCount(3, $report->created);
        [$dungeon, $inquiry, $race] = $report->created;
        self::assertSame(['Donjon', 2, 1, 5, 'tabletop.events:1'], [$dungeon->title, $dungeon->tables, $dungeon->minSeats, $dungeon->maxSeats, $dungeon->source]);
        self::assertEquals(new Fee(1500, 'CAD'), $dungeon->fee);
        self::assertSame('fr', $inquiry->language);
        self::assertSame($dungeon->room, $inquiry->room);
        self::assertSame($dungeon->slot, $inquiry->slot);
        self::assertSame('Samedi matin', $this->programme->slot($dungeon->slot)->name);
        self::assertSame('2027-05-01 14:00 – 16:30', $this->programme->slot($race->slot)->name);
        self::assertSame(['Bar', 1], [$this->programme->room($race->room)->name, $this->programme->room($race->room)->tables]);
        self::assertSame(['Hall', 3], [$this->programme->room($dungeon->room)->name, $this->programme->room($dungeon->room)->tables]);
        self::assertSame(['tabletop.events:4' => 'The event is cancelled.'], $report->skipped);
        self::assertSame([[], [], [], []], [$report->unchanged, $report->changed, $report->missing, $report->refused]);
    }

    public function testExistingRoomsAndSlotsAreUsed(): void
    {
        $hall = $this->programme->addRoom('Hall', 10);
        $morning = $this->programme->addSlot('Matin', $this->at('09:00'), $this->at('13:00'));
        $session = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]))->created[0];

        self::assertSame($hall->id, $session->room);
        self::assertSame($morning->id, $session->slot);
        self::assertCount(1, $this->store->rooms());
        self::assertCount(1, $this->store->slots());
        self::assertSame($morning->id, $this->import->import($this->imported([$this->session('2', 'Autre', '09:00', '13:00', ' Hall ')]))->created[0]->slot);
        self::assertCount(1, $this->store->rooms());
    }

    public function testASlotOfAnotherEndIsAnotherSlot(): void
    {
        $this->programme->addSlot('Matin', $this->at('09:00'), $this->at('12:00'));
        $this->programme->addSlot('Matin', $this->at('10:00'), $this->at('13:00'));

        $session = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]))->created[0];

        self::assertCount(3, $this->store->slots());
        self::assertSame($this->at('09:00')->getTimestamp(), $this->programme->slot($session->slot)->interval->from);
    }

    public function testARoomOfManySessionsHoldsAtMostFiveHundredTables(): void
    {
        $sessions = [];

        for ($i = 1; $i <= 3; ++$i) {
            $sessions[] = $this->session((string) $i, 'Partie '.$i, '0'.$i.':00', '0'.$i.':30', 'Hall', tables: 200);
        }

        $report = $this->import->import($this->imported($sessions));

        self::assertCount(3, $report->created);
        self::assertSame(500, $this->programme->room($report->created[0]->room)->tables);
    }

    public function testASessionAlreadyImportedIsKeptAsItIs(): void
    {
        $first = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall', fee: new Fee(1500, 'CAD'))]))->created[0];
        $report = $this->import->import($this->imported([$this->session('1', ' Donjon ', '09:00', '13:00', ' Hall', fee: new Fee(1500, 'CAD'))]));

        self::assertEquals([$first], $report->unchanged);
        self::assertSame([[], [], []], [$report->created, $report->changed, $report->missing]);
        self::assertCount(1, $this->store->sessions());
    }

    /**
     * @return iterable<string, array{ImportedSession}>
     */
    public static function changes(): iterable
    {
        $session = static fn (string $title = 'Donjon', string $start = '09:00', string $end = '13:00', string $room = 'Hall', int $tables = 1, int $minSeats = 1, int $maxSeats = 6, ?string $language = 'fr', ?Fee $fee = new Fee(1500, 'CAD')): ImportedSession => new ImportedSession(
            'tabletop.events:1',
            $title,
            new DateTimeImmutable('2027-05-01 '.$start, new DateTimeZone('America/Toronto')),
            new DateTimeImmutable('2027-05-01 '.$end, new DateTimeZone('America/Toronto')),
            $room,
            $tables,
            $minSeats,
            $maxSeats,
            $language,
            $fee,
        );

        yield 'title' => [$session(title: 'Donjons')];
        yield 'start' => [$session(start: '09:30')];
        yield 'end' => [$session(end: '12:00')];
        yield 'room' => [$session(room: 'Bar')];
        yield 'tables' => [$session(tables: 2)];
        yield 'minimum' => [$session(minSeats: 2)];
        yield 'maximum' => [$session(maxSeats: 5)];
        yield 'language' => [$session(language: 'en')];
        yield 'fee' => [$session(fee: new Fee(1600, 'CAD'))];
        yield 'no fee' => [$session(fee: null)];
    }

    #[DataProvider('changes')]
    public function testASessionChangedAtItsSourceIsReportedNotOverwritten(ImportedSession $changed): void
    {
        $first = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall', language: 'fr', fee: new Fee(1500, 'CAD'))]))->created[0];
        $report = $this->import->import($this->imported([$changed]));

        self::assertEquals([$first], $report->changed);
        self::assertSame([[], []], [$report->created, $report->unchanged]);
        self::assertEquals($first, $this->store->session($first->id));
    }

    public function testANewSessionAfterAKnownOneIsScheduled(): void
    {
        $this->programme->addRoom('Hall', 10);
        $first = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]))->created[0];
        $report = $this->import->import($this->imported([
            $this->session('1', 'Donjon', '09:00', '13:00', 'Hall'),
            $this->session('2', 'Enquête', '09:00', '13:00', 'Hall'),
        ]));

        self::assertEquals([$first], $report->unchanged);
        self::assertSame(['Enquête'], array_map(static fn (Session $session): string => $session->title, $report->created));
    }

    public function testASessionWhoseSlotOrRoomIsGoneIsChanged(): void
    {
        $first = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]))->created[0];
        $this->store->removeSlot($first->slot);

        self::assertEquals([$first], $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]))->changed);

        $other = $this->import->import($this->imported([$this->session('2', 'Enquête', '14:00', '15:00', 'Bar')]))->created[0];
        $this->store->removeRoom($other->room);

        self::assertEquals([$other], $this->import->import($this->imported([$this->session('2', 'Enquête', '14:00', '15:00', 'Bar')]))->changed);
    }

    public function testAFreeSessionGivenAFeeIsChanged(): void
    {
        $first = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]))->created[0];

        self::assertEquals([$first], $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall', fee: new Fee(1, 'CAD'))]))->changed);
    }

    public function testASessionTheSourceNoLongerGivesIsReportedMissing(): void
    {
        $this->programme->addRoom('Hall', 10);
        [$kept, $gone] = $this->import->import($this->imported([
            $this->session('1', 'Donjon', '09:00', '13:00', 'Hall'),
            $this->session('2', 'Enquête', '09:00', '13:00', 'Hall'),
        ]))->created;
        $this->programme->schedule('Partie locale', $kept->slot, $kept->room);
        $this->programme->schedule('Ailleurs', $kept->slot, $kept->room, source: 'warhorn:2');

        $report = $this->import->import($this->imported([$this->session('1', 'Donjon', '09:00', '13:00', 'Hall')]));

        self::assertEquals([$gone], $report->missing);
        self::assertEquals([$kept], $report->unchanged);
        self::assertNotNull($this->store->session($gone->id));
    }

    public function testASessionTheProgrammeRefusesIsReportedAndTheOthersScheduled(): void
    {
        $this->programme->addRoom('Hall', 1);
        $report = $this->import->import($this->imported([
            $this->session('1', 'Donjon', '09:00', '13:00', 'Hall'),
            $this->session('2', 'Enquête', '10:00', '11:00', 'Hall'),
            $this->session('3', 'Course', '09:00', '13:00', 'Bar', maxSeats: 101),
            $this->session('4', 'Retour', '13:00', '13:00', 'Bar'),
            $this->session('5', 'Suite', '14:00', '15:00', 'Hall'),
        ]));

        self::assertSame(['Donjon', 'Suite'], array_map(static fn (Session $session): string => $session->title, $report->created));
        self::assertSame(['tabletop.events:2', 'tabletop.events:3', 'tabletop.events:4'], array_keys($report->refused));
        self::assertSame('The room "'.$report->created[0]->room.'" has 0 table(s) free in that slot.', $report->refused['tabletop.events:2']);
        self::assertStringContainsString('A table takes at least one player', $report->refused['tabletop.events:3']);
        self::assertStringContainsString('A span ends after it starts', $report->refused['tabletop.events:4']);
    }

    /**
     * @param list<ImportedSession> $sessions
     * @param array<string, string> $skipped
     */
    private function imported(array $sessions, array $skipped = []): ImportedProgramme
    {
        return new ImportedProgramme('tabletop.events:', $sessions, $skipped);
    }

    private function session(string $id, string $title, string $start, string $end, string $room, int $tables = 1, int $maxSeats = 6, ?string $language = null, ?Fee $fee = null, ?string $slotName = null): ImportedSession
    {
        return new ImportedSession('tabletop.events:'.$id, $title, $this->at($start), $this->at($end), $room, $tables, 1, $maxSeats, $language, $fee, $slotName);
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-05-01 '.$time, new DateTimeZone('America/Toronto'));
    }
}
