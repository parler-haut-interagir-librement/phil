<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit;

use Phil\Availability\Absence;
use Phil\Availability\AbsenceList;
use Phil\Availability\AbsenceReason;
use Phil\Availability\Exception\InvalidAbsence;
use Phil\Availability\Internal\Text;
use Phil\Availability\PublicAbsence;
use Phil\Availability\Tests\Support\Time;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Absence::class)]
#[CoversClass(AbsenceList::class)]
#[CoversClass(InvalidAbsence::class)]
#[CoversClass(PublicAbsence::class)]
#[CoversClass(Text::class)]
final class AbsenceTest extends TestCase
{
    private function absence(string $id = 'a-1', string $resource = 'ana', ?string $publicNote = null, ?string $privateNote = null, ?string $forwardTo = null, bool $showsReason = false): Absence
    {
        return new Absence($id, $resource, Time::span('2027-03-01 09:00', '2027-03-01 12:00'), AbsenceReason::Sickness, $showsReason, $publicNote, $privateNote, $forwardTo);
    }

    #[DataProvider('identifiers')]
    public function testAnIdentifierIsOneLineOf255BytesAtMost(string $identifier, bool $accepted): void
    {
        $refused = [];

        foreach (['absence', 'resource', 'resource forwarded to'] as $what) {
            try {
                match ($what) {
                    'absence' => $this->absence(id: $identifier),
                    'resource' => $this->absence(resource: $identifier),
                    default => $this->absence(forwardTo: $identifier),
                };
            } catch (InvalidAbsence $invalid) {
                self::assertStringContainsString('identifier of the '.$what.' is', $invalid->getMessage());
                $refused[] = $what;
            }
        }

        self::assertSame($accepted ? [] : ['absence', 'resource', 'resource forwarded to'], $refused);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function identifiers(): iterable
    {
        yield 'empty' => ['', false];
        yield 'blank' => [' ', false];
        yield 'one byte' => ['1', true];
        yield '255 bytes' => [str_repeat('a', 255), true];
        yield '256 bytes' => [str_repeat('a', 256), false];
        yield '256 bytes in 128 characters' => [str_repeat('é', 128), false];
        yield 'two lines' => ["a\nb", false];
        yield 'a tab' => ["a\tb", false];
        yield 'a control character' => ["a\x07b", false];
        yield 'not UTF-8' => ["a\xC3\x28", false];
    }

    #[DataProvider('notes')]
    public function testANoteIsATextOf1000CharactersAtMost(string $note, bool $accepted): void
    {
        $refused = 0;

        foreach ([true, false] as $public) {
            try {
                $this->absence(publicNote: $public ? $note : null, privateNote: $public ? null : $note);
            } catch (InvalidAbsence $invalid) {
                self::assertSame('A note is a text of 1 to 1000 characters.', $invalid->getMessage());
                ++$refused;
            }
        }

        self::assertSame($accepted ? 0 : 2, $refused);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function notes(): iterable
    {
        yield 'empty' => ['', false];
        yield 'blank' => [" \n ", false];
        yield '1000 characters of two bytes' => [str_repeat('é', 1000), true];
        yield '1001 characters' => [str_repeat('a', 1001), false];
        yield 'several lines' => ["Back on Monday.\r\n\tBen answers.", true];
        yield 'a control character' => ["Back\x00soon", false];
        yield 'not UTF-8' => ["\xFF", false];
    }

    public function testAResourceDoesNotForwardToItself(): void
    {
        $this->expectException(InvalidAbsence::class);
        $this->expectExceptionMessageIsOrContains('does not forward its bookings to itself');

        $this->absence(forwardTo: 'ana');
    }

    public function testVisitorsReadNeitherThePrivateNoteNorTheForwardingNorTheReason(): void
    {
        $absence = $this->absence(publicNote: 'Back soon.', privateNote: 'Surgery.', forwardTo: 'ben');
        $public = $absence->forVisitors();

        self::assertSame(['resourceId' => 'ana', 'interval' => $absence->interval, 'reason' => null, 'note' => 'Back soon.'], get_object_vars($public));
    }

    public function testVisitorsReadTheReasonWhenItIsShown(): void
    {
        self::assertSame(AbsenceReason::Sickness, $this->absence(showsReason: true)->forVisitors()->reason);
    }

    public function testNothingIsShownUnlessAsked(): void
    {
        $absence = new Absence('a-1', 'ana', Time::span('2027-03-01 09:00', '2027-03-01 12:00'), AbsenceReason::Leave);

        self::assertNull($absence->forVisitors()->reason);
        self::assertNull($absence->forVisitors()->note);
    }

    public function testASpanThatOnlyTouchesTheAbsenceIsNotDuringIt(): void
    {
        $absence = $this->absence();

        self::assertFalse($absence->during(Time::span('2027-03-01 08:00', '2027-03-01 09:00')));
        self::assertTrue($absence->during(Time::span('2027-03-01 08:00', '2027-03-01 09:01')));
        self::assertTrue($absence->during(Time::span('2027-03-01 11:59', '2027-03-01 13:00')));
        self::assertFalse($absence->during(Time::span('2027-03-01 12:00', '2027-03-01 13:00')));
    }

    public function testAListGivesTheAbsencesOfAResourceByStart(): void
    {
        $late = new Absence('late', 'ana', Time::span('2027-03-03 09:00', '2027-03-03 12:00'));
        $early = new Absence('early', 'ana', Time::span('2027-03-02 09:00', '2027-03-02 12:00'));
        $other = new Absence('other', 'ben', Time::span('2027-03-02 09:00', '2027-03-02 12:00'));
        $outside = new Absence('outside', 'ana', Time::span('2027-03-04 00:00', '2027-03-05 00:00'));
        $list = new AbsenceList($outside, $late, $other, $early);

        self::assertSame([$early, $late], $list->during('ana', Time::span('2027-03-01 00:00', '2027-03-04 00:00')));
        self::assertSame([], $list->during('zoe', Time::span('2027-03-01 00:00', '2027-03-04 00:00')));
        self::assertSame([], new AbsenceList()->absences);
    }
}
