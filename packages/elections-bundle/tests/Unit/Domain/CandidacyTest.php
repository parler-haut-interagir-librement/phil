<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Candidacy::class)]
final class CandidacyTest extends TestCase
{
    use AssertsThrown;

    public function testACandidacyChecksWhatItIsMadeOf(): void
    {
        $at = new DateTimeImmutable('2026-12-05 10:00:00 UTC');

        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => new Candidacy('nope', '01JDRZ0000000000000000000A', 'ann', 'Ann', null, $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => new Candidacy('01JDRZ0000000000000000001A', 'nope', 'ann', 'Ann', null, $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => new Candidacy('01JDRZ0000000000000000001A', '01JDRZ0000000000000000000A', 'a@b', 'Ann', null, $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => new Candidacy('01JDRZ0000000000000000001A', '01JDRZ0000000000000000000A', 'ann', '', null, $at));
        self::assertThrown(InvalidElection::class, null, static fn (): Candidacy => new Candidacy('01JDRZ0000000000000000001A', '01JDRZ0000000000000000000A', 'ann', 'Ann', "Bell\x07", $at));
        self::assertNull($this->candidacy()->statement());
        self::assertSame('01JDRZ0000000000000000001A', $this->candidacy()->id());
        self::assertSame('01JDRZ0000000000000000000A', $this->candidacy()->electionId());
        self::assertSame('ann', $this->candidacy()->member());
        self::assertSame('Ann', $this->candidacy()->name());
        self::assertSame([], $this->candidacy()->answers());
        self::assertTrue($this->candidacy()->isStanding());
        self::assertEquals($at, $this->candidacy()->updatedAt());
    }

    public function testAnswersByThePositionOfTheirQuestion(): void
    {
        $candidacy = $this->candidacy();
        $candidacy->answer([2 => ' Last. ', 0 => 'First.'], 3, new DateTimeImmutable('2026-12-06 10:00:00 UTC'));

        self::assertSame([0 => 'First.', 2 => 'Last.'], $candidacy->answers());
        self::assertEquals(new DateTimeImmutable('2026-12-06 10:00:00 UTC'), $candidacy->updatedAt());

        $candidacy->answer([0 => ' ', 1 => 'Middle.'], 3, new DateTimeImmutable('2026-12-06 11:00:00 UTC'));

        self::assertSame([1 => 'Middle.'], $candidacy->answers());

        foreach ([[-1 => 'No.'], [3 => 'No.'], ['first' => 'No.'], [0 => 12]] as $answers) {
            self::assertThrown(InvalidElection::class, 'An answer is a text given by the position of its question, from 0 to 2.', static fn () => $candidacy->answer($answers, 3, new DateTimeImmutable('2026-12-06 12:00:00 UTC')));
        }

        self::assertThrown(InvalidElection::class, null, static fn () => $candidacy->answer([0 => "Bell\x07"], 3, new DateTimeImmutable('2026-12-06 12:00:00 UTC')));
        self::assertSame([1 => 'Middle.'], $candidacy->answers());
    }

    public function testThePrimaryEliminatesACandidacy(): void
    {
        $candidacy = $this->candidacy();
        $candidacy->eliminate(new DateTimeImmutable('2026-12-12 00:00:00 UTC'));

        self::assertSame(CandidacyState::Eliminated, $candidacy->state());
        self::assertFalse($candidacy->isStanding());
        self::assertEquals(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), $candidacy->updatedAt());
        self::assertThrown(ActionNotAllowed::class, 'A candidacy that no longer stands cannot be eliminated.', static fn () => $candidacy->eliminate(new DateTimeImmutable('2026-12-12 00:00:00 UTC')));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy that no longer stands cannot be withdrawn.', static fn () => $candidacy->withdraw(new DateTimeImmutable('2026-12-12 00:00:00 UTC')));
    }

    public function testACandidacyThatNoLongerStandsIsNotChanged(): void
    {
        $candidacy = $this->candidacy();
        $candidacy->withdraw(new DateTimeImmutable('2026-12-06 10:00:00 UTC'));

        $at = new DateTimeImmutable('2026-12-06 11:00:00 UTC');

        self::assertSame(CandidacyState::Withdrawn, $candidacy->state());
        self::assertFalse($candidacy->isStanding());
        self::assertEquals(new DateTimeImmutable('2026-12-06 10:00:00 UTC'), $candidacy->updatedAt());
        self::assertThrown(ActionNotAllowed::class, 'A candidacy that no longer stands cannot be revised.', static fn () => $candidacy->revise('Ann', null, $at));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy that no longer stands cannot be answered.', static fn () => $candidacy->answer([], 1, $at));
        self::assertThrown(ActionNotAllowed::class, 'A candidacy that no longer stands cannot be disqualified.', static fn () => $candidacy->disqualify('No.', $at));
        self::assertNull($candidacy->reason());
    }

    public function testARevisionAndADisqualification(): void
    {
        $candidacy = $this->candidacy();
        $candidacy->revise(' Ann E. ', ' New. ', new DateTimeImmutable('2026-12-06 10:00:00 UTC'));

        self::assertSame('Ann E.', $candidacy->name());
        self::assertSame('New.', $candidacy->statement());
        self::assertEquals(new DateTimeImmutable('2026-12-06 10:00:00 UTC'), $candidacy->updatedAt());

        self::assertThrown(InvalidElection::class, null, static fn () => $candidacy->disqualify('', new DateTimeImmutable('2026-12-06 11:00:00 UTC')));
        self::assertTrue($candidacy->isStanding());

        $candidacy->disqualify(' Suspended. ', new DateTimeImmutable('2026-12-06 11:00:00 UTC'));

        self::assertSame('Suspended.', $candidacy->reason());
        self::assertEquals(new DateTimeImmutable('2026-12-06 11:00:00 UTC'), $candidacy->updatedAt());
    }

    public function testAnErasedMemberIsForgotten(): void
    {
        $candidacy = $this->candidacy();
        $candidacy->answer(['To help.'], 1, new DateTimeImmutable('2026-12-06 10:00:00 UTC'));

        self::assertFalse($candidacy->forget('bob', 'ghost', 'Ghost'));
        self::assertSame('ann', $candidacy->member());
        self::assertTrue($candidacy->forget('ann', 'ghost', 'Ghost'));
        self::assertSame('ghost-'.$candidacy->id(), $candidacy->member());
        self::assertSame('Ghost', $candidacy->name());
        self::assertNull($candidacy->statement());
        self::assertSame([], $candidacy->answers());
        self::assertThrown(InvalidElection::class, null, static fn (): bool => $candidacy->forget($candidacy->member(), 'g@st', 'Ghost'));
        self::assertThrown(InvalidElection::class, null, static fn (): bool => $candidacy->forget($candidacy->member(), 'ghost', ''));
    }

    public function testACandidacyIsRestoredAsKept(): void
    {
        $candidacy = Candidacy::restore(
            '01JDRZ0000000000000000001A',
            '01JDRZ0000000000000000000A',
            'ann',
            'Ann',
            'Hi.',
            new DateTimeImmutable('2026-12-05 10:00:00 UTC'),
            [1 => 'Yes.'],
            CandidacyState::Disqualified,
            'Suspended.',
            new DateTimeImmutable('2026-12-06 10:00:00 UTC'),
        );

        self::assertSame([1 => 'Yes.'], $candidacy->answers());
        self::assertSame(CandidacyState::Disqualified, $candidacy->state());
        self::assertSame('Suspended.', $candidacy->reason());
        self::assertEquals(new DateTimeImmutable('2026-12-06 10:00:00 UTC'), $candidacy->updatedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-05 10:00:00 UTC'), $candidacy->createdAt());
    }

    private function candidacy(): Candidacy
    {
        return new Candidacy('01JDRZ0000000000000000001A', '01JDRZ0000000000000000000A', 'ann', 'Ann', ' ', new DateTimeImmutable('2026-12-05 10:00:00 UTC'));
    }

    public function testACandidacyWithdrawsOnce(): void
    {
        $candidacy = new Candidacy('01JDRZ0000000000000000001A', '01JDRZ0000000000000000000A', 'ann', 'Ann', null, new DateTimeImmutable('2026-12-05 10:00:00 UTC'));
        $candidacy->withdraw(new DateTimeImmutable('2026-12-05 11:00:00 UTC'));

        self::assertThrown(ActionNotAllowed::class, null, static function () use ($candidacy): void {
            $candidacy->withdraw(new DateTimeImmutable('2026-12-05 12:00:00 UTC'));
        });
        self::assertEquals(new DateTimeImmutable('2026-12-05 11:00:00 UTC'), $candidacy->updatedAt());
    }
}
