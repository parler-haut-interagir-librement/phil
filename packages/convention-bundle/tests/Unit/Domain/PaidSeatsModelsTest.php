<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ConventionBundle\Domain\Event\GameMasterWithdrew;
use Phil\ConventionBundle\Domain\Event\PaidSeatReleased;
use Phil\ConventionBundle\Domain\Event\ReleaseReason;
use Phil\ConventionBundle\Domain\Exception\InvalidImport;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Fee::class)]
#[CoversClass(Session::class)]
#[CoversClass(SignUp::class)]
#[CoversClass(PaidSeatReleased::class)]
#[CoversClass(GameMasterWithdrew::class)]
#[CoversClass(InvalidImport::class)]
final class PaidSeatsModelsTest extends TestCase
{
    public function testAFeeKeepsWhatItIsGiven(): void
    {
        $fee = new Fee(1500, 'CAD');

        self::assertSame(1500, $fee->minorUnits);
        self::assertSame('CAD', $fee->currency);
        self::assertTrue($fee->equals(new Fee(1500, 'CAD')));
        self::assertFalse($fee->equals(new Fee(1501, 'CAD')));
        self::assertFalse($fee->equals(new Fee(1500, 'EUR')));
        self::assertFalse($fee->equals(null));
        self::assertSame(1, new Fee(1, 'JPY')->minorUnits);
        self::assertSame(Fee::MAX_MINOR_UNITS, new Fee(Fee::MAX_MINOR_UNITS, 'CAD')->minorUnits);
    }

    #[TestWith([0, 'CAD', 'A fee is 1 to 100000000 minor units of its currency.'])]
    #[TestWith([100_000_001, 'CAD', 'A fee is 1 to 100000000 minor units of its currency.'])]
    #[TestWith([1500, 'cad', 'The currency of a fee is an ISO 4217 code, such as "CAD".'])]
    #[TestWith([1500, 'CADX', 'The currency of a fee is an ISO 4217 code, such as "CAD".'])]
    #[TestWith([1500, "CAD\n", 'The currency of a fee is an ISO 4217 code, such as "CAD".'])]
    public function testAFeeIsRefused(int $minorUnits, string $currency, string $message): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Fee($minorUnits, $currency);
    }

    public function testASessionKeepsItsFeeAndSource(): void
    {
        $session = new Session('g1', 'Partie', 's1', 'r1', fee: $fee = new Fee(1500, 'CAD'), source: str_repeat('s', Session::MAX_SOURCE));

        self::assertSame($fee, $session->fee);
        self::assertTrue($session->isPaid());
        self::assertSame(str_repeat('s', 100), $session->source);
        self::assertFalse(new Session('g1', 'Partie', 's1', 'r1')->isPaid());

        $published = $session->publishedAs('e1');

        self::assertSame($fee, $published->fee);
        self::assertSame($session->source, $published->source);
    }

    #[TestWith([''])]
    #[TestWith(['ssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssssss1'])]
    public function testTheSourceOfASessionIsBounded(string $source): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('The source of a session is 1 to 100 bytes long.');

        new Session('g1', 'Partie', 's1', 'r1', source: $source);
    }

    public function testASignUpKeepsItsOrder(): void
    {
        $signUp = new SignUp('u1', 'g1', 'ana', Role::Player, null, null, new DateTimeImmutable(), str_repeat('n', SignUp::ORDER));

        self::assertSame(str_repeat('n', 64), $signUp->order);
        self::assertSame($signUp->order, $signUp->seatAt(2)->order);
        self::assertNull(new SignUp('u1', 'g1', 'ana', Role::GameMaster, 1, null, new DateTimeImmutable())->order);
    }

    #[TestWith(['', 'player'])]
    #[TestWith(['nnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnnn', 'player'])]
    #[TestWith(['NO-1', 'game_master'])]
    public function testTheOrderOfASignUpIsAPlayersOfBoundedLength(string $order, string $role): void
    {
        $this->expectException(InvalidProgramme::class);
        $this->expectExceptionMessageIsOrContains('A player pays a seat by an order of 1 to 64 bytes; a game master pays nothing.');

        new SignUp('u1', 'g1', 'ana', Role::from($role), 1, null, new DateTimeImmutable(), $order);
    }

    public function testTheEventsKeepWhatTheyAreGiven(): void
    {
        $signUp = new SignUp('u1', 'g1', 'ana', Role::Player, 1, null, new DateTimeImmutable(), 'NO-1');
        $released = new PaidSeatReleased($signUp, 'NO-1', $fee = new Fee(1500, 'CAD'), ReleaseReason::Withdrawn);
        $left = new GameMasterWithdrew('g1', 2, 'ben', ['ana', 'cy']);

        self::assertSame([$signUp, 'NO-1', $fee, ReleaseReason::Withdrawn], [$released->signUp, $released->order, $released->fee, $released->reason]);
        self::assertSame(['g1', 2, 'ben', ['ana', 'cy']], [$left->session, $left->table, $left->gameMaster, $left->players]);
    }

    public function testAnImportRefusedSaysWhy(): void
    {
        self::assertSame('The programme cannot be imported: the document is not JSON.', InvalidImport::because('the document is not JSON.')->getMessage());
    }
}
