<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExpenseSplit\Dispute;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Member;
use Phil\ExpenseSplit\Settlement;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Member::class)]
#[CoversClass(Dispute::class)]
#[CoversClass(Settlement::class)]
final class PartsTest extends TestCase
{
    public function testAMemberKeepsItsIdAndName(): void
    {
        $member = Member::of('ana', ' Ana  Tremblay ');

        self::assertSame(['ana', 'Ana Tremblay'], [$member->id, $member->name]);
    }

    public function testAMemberBreakingARuleIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the name of a member is longer than 100 characters'));

        Member::of('ana', str_repeat('a', 101));
    }

    public function testAMemberWithABadIdIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the id of a member, "a b", is not 1 to 64 letters, digits, "-" or "_"'));

        Member::of('a b', 'Ana');
    }

    public function testADisputeKeepsItsMemberReasonAndMoment(): void
    {
        $dispute = Dispute::of('ben', ' Not  rented ', new DateTimeImmutable('2026-12-11 10:00:00.5', new DateTimeZone('America/Toronto')));

        self::assertSame(['ben', 'Not rented', '2026-12-11T15:00:00.000000+00:00'], [$dispute->memberId, $dispute->reason, $dispute->at->format('Y-m-d\TH:i:s.uP')]);
    }

    public function testADisputeWithABadMemberIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the id of the member who disputes, "", is not 1 to 64 letters, digits, "-" or "_"'));

        Dispute::of('', 'Not rented', new DateTimeImmutable());
    }

    public function testADisputeWithATooLongReasonIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the reason of a dispute is longer than 500 characters'));

        Dispute::of('ben', str_repeat('a', 501), new DateTimeImmutable());
    }

    public function testASettlementKeepsItsParts(): void
    {
        $cad = Currency::of('CAD');
        $settlement = Settlement::of('s1', 'ben', 'ana', Money::of(500, $cad), new DateTimeImmutable('2026-12-11 10:00:00.5', new DateTimeZone('America/Toronto')), ' Interac ');

        self::assertSame(['s1', 'ben', 'ana', 500, '2026-12-11T15:00:00.000000+00:00', 'Interac'], [
            $settlement->id,
            $settlement->fromId,
            $settlement->toId,
            $settlement->amount->minorUnits,
            $settlement->at->format('Y-m-d\TH:i:s.uP'),
            $settlement->note,
        ]);
        self::assertNull(Settlement::of('s1', 'ben', 'ana', Money::of(500, $cad), new DateTimeImmutable())->note);
    }

    public function testASettlementToOneselfIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('"ana" cannot reimburse themselves'));

        Settlement::of('s1', 'ana', 'ana', Money::of(500, Currency::of('CAD')), new DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string, string, string, int, ?string, string}>
     */
    public static function badSettlements(): iterable
    {
        yield 'id' => ['s 1', 'ben', 'ana', 500, null, 'the id of a settlement, "s 1", is not 1 to 64 letters, digits, "-" or "_"'];
        yield 'payer' => ['s1', 'b n', 'ana', 500, null, 'the id of the member who pays, "b n", is not 1 to 64 letters, digits, "-" or "_"'];
        yield 'payee' => ['s1', 'ben', 'a a', 500, null, 'the id of the member who is paid, "a a", is not 1 to 64 letters, digits, "-" or "_"'];
        yield 'amount' => ['s1', 'ben', 'ana', 0, null, 'the amount of a settlement, 0.00 CAD, is not above zero and at most 1000000000000 units'];
        yield 'note' => ['s1', 'ben', 'ana', 500, str_repeat('a', 201), 'the note of a settlement is longer than 200 characters'];
    }

    #[DataProvider('badSettlements')]
    public function testASettlementBreakingARuleIsRefused(string $id, string $from, string $to, int $units, ?string $note, string $reason): void
    {
        $this->expectExceptionObject(InvalidGroup::because($reason));

        Settlement::of($id, $from, $to, Money::of($units, Currency::of('CAD')), new DateTimeImmutable(), $note);
    }
}
