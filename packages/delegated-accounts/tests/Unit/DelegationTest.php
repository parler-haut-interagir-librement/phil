<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Tests\Unit;

use DateTimeImmutable;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use Phil\DelegatedAccounts\DelegationStatus;
use Phil\DelegatedAccounts\Exception\InvalidDelegation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Delegation::class)]
#[CoversClass(InvalidDelegation::class)]
final class DelegationTest extends TestCase
{
    public function testItKeepsWhatWasGrantedWithItsRightsSorted(): void
    {
        $delegation = Delegation::until('d1', DelegationKind::Assistant, 'camille', 'desk', ['tickets.sell', 'checkin.scan', 'tickets.sell'], self::at('16:00'), self::at('18:00'), 'manager', self::at('09:00'), 'front-desk');

        self::assertSame('d1', $delegation->id);
        self::assertSame(DelegationKind::Assistant, $delegation->kind);
        self::assertSame('camille', $delegation->actorId);
        self::assertSame('desk', $delegation->subjectId);
        self::assertSame(['checkin.scan', 'tickets.sell'], $delegation->rights);
        self::assertEquals(self::at('16:00'), $delegation->startsAt);
        self::assertEquals(self::at('18:00'), $delegation->endsAt);
        self::assertFalse($delegation->endUnknown);
        self::assertSame('front-desk', $delegation->context);
        self::assertSame('manager', $delegation->grantedBy);
        self::assertEquals(self::at('09:00'), $delegation->grantedAt);
        self::assertNull($delegation->revokedAt);
        self::assertNull($delegation->revokedBy);
    }

    public function testTheWindowIsHalfOpen(): void
    {
        $delegation = self::shift('16:00', '18:00');

        self::assertSame(DelegationStatus::Upcoming, $delegation->status(self::at('15:59')));
        self::assertSame(DelegationStatus::Active, $delegation->status(self::at('16:00')));
        self::assertSame(DelegationStatus::Active, $delegation->status(self::at('17:59')));
        self::assertSame(DelegationStatus::Expired, $delegation->status(self::at('18:00')));
        self::assertTrue($delegation->holdsAt(self::at('16:00')));
        self::assertFalse($delegation->holdsAt(self::at('18:00')));
        self::assertFalse($delegation->holdsAt(self::at('15:00')));
    }

    public function testADelegationWithNoEndHoldsForever(): void
    {
        $delegation = self::shift('16:00', null);

        self::assertSame(DelegationStatus::Active, $delegation->status(new DateTimeImmutable('2099-01-01T00:00:00Z')));
        self::assertNull($delegation->effectiveEnd());
    }

    public function testAnUnknownEndIsListedAndNeverHeld(): void
    {
        $delegation = Delegation::withUnknownEnd('d2', DelegationKind::Assistant, 'camille', 'desk', ['tickets.sell'], self::at('16:00'), 'provider', self::at('09:00'), 'front-desk');

        self::assertTrue($delegation->endUnknown);
        self::assertNull($delegation->endsAt);
        self::assertSame('front-desk', $delegation->context);
        self::assertSame(DelegationStatus::Upcoming, $delegation->status(self::at('15:00')));
        self::assertSame(DelegationStatus::EndUnknown, $delegation->status(self::at('17:00')));
        self::assertFalse($delegation->holdsAt(self::at('17:00')));
        self::assertFalse($delegation->endsDuring(self::at('16:00'), self::at('20:00')));
        self::assertNull(Delegation::withUnknownEnd('d3', DelegationKind::Assistant, 'a', 'b', [], self::at('16:00'), 'p', self::at('09:00'))->context);
    }

    public function testARevocationEndsItAtOnceAndOnlyOnce(): void
    {
        $delegation = self::shift('16:00', '20:00');
        $revoked = $delegation->revoked('manager', self::at('17:00'));

        self::assertNull($delegation->revokedAt);
        self::assertEquals(self::at('17:00'), $revoked->revokedAt);
        self::assertSame('manager', $revoked->revokedBy);
        self::assertSame(DelegationStatus::Active, $revoked->status(self::at('16:59')));
        self::assertSame(DelegationStatus::Revoked, $revoked->status(self::at('17:00')));
        self::assertSame(DelegationStatus::Revoked, $revoked->status(self::at('21:00')));
        self::assertEquals(self::at('17:00'), $revoked->effectiveEnd());
        self::assertSame($revoked, $revoked->revoked('other', self::at('18:00')));

        $same = [$delegation->id, $delegation->kind, $delegation->actorId, $delegation->subjectId, $delegation->rights, $delegation->startsAt, $delegation->endsAt, $delegation->endUnknown, $delegation->context, $delegation->grantedBy, $delegation->grantedAt];
        self::assertEquals($same, [$revoked->id, $revoked->kind, $revoked->actorId, $revoked->subjectId, $revoked->rights, $revoked->startsAt, $revoked->endsAt, $revoked->endUnknown, $revoked->context, $revoked->grantedBy, $revoked->grantedAt]);
    }

    public function testAnUnknownEndRevokedDuringTheShiftWasNeverHeldSoIsNotListed(): void
    {
        $revoked = Delegation::withUnknownEnd('d2', DelegationKind::Assistant, 'camille', 'desk', [], self::at('09:00'), 'provider', self::at('08:00'))->revoked('m', self::at('17:00'));

        self::assertFalse($revoked->endsDuring(self::at('16:00'), self::at('20:00')));
        self::assertEquals(self::at('17:00'), $revoked->effectiveEnd());
    }

    public function testARevocationBeforeTheStartWinsOverUpcoming(): void
    {
        $revoked = self::shift('16:00', '20:00')->revoked('manager', self::at('10:00'));

        self::assertSame(DelegationStatus::Revoked, $revoked->status(self::at('11:00')));
    }

    public function testOfTwoRevocationsAtTheSameInstantTheFirstRecordedStays(): void
    {
        $revoked = self::shift('16:00', '20:00')->revoked('first', self::at('17:00'));

        self::assertSame('first', $revoked->revoked('second', self::at('17:00'))->revokedBy);
    }

    public function testTheEffectiveEndIsTheEarlierOfTheEndAndTheRevocation(): void
    {
        self::assertEquals(self::at('18:00'), self::shift('16:00', '18:00')->revoked('m', self::at('19:00'))->effectiveEnd());
        self::assertEquals(self::at('17:00'), self::shift('16:00', '18:00')->revoked('m', self::at('17:00'))->effectiveEnd());
        self::assertEquals(self::at('17:00'), self::shift('16:00', null)->revoked('m', self::at('17:00'))->effectiveEnd());
        self::assertEquals(self::at('18:00'), self::shift('16:00', '18:00')->revoked('m', self::at('18:00'))->effectiveEnd());
    }

    public function testItGrantsOnlyTheExactRight(): void
    {
        $delegation = Delegation::until('d1', DelegationKind::Assistant, 'a', 'b', ['orders.view'], self::at('16:00'), null, 'm', self::at('09:00'));

        self::assertTrue($delegation->grants('orders.view'));
        self::assertFalse($delegation->grants('orders.*'));
        self::assertFalse($delegation->grants('orders'));
    }

    /**
     * Camille's access ends at 18:00 during the 16:00–20:00 shift; a permanent one and one until 21:00 stay out.
     *
     * @return iterable<string, array{Delegation, bool}>
     */
    public static function shifts(): iterable
    {
        yield 'ends during the shift' => [self::shift('09:00', '18:00'), true];
        yield 'no end' => [self::shift('09:00', null), false];
        yield 'ends after the shift' => [self::shift('09:00', '21:00'), false];
        yield 'ends as the shift ends' => [self::shift('09:00', '20:00'), false];
        yield 'ended as the shift starts' => [self::shift('09:00', '16:00'), false];
        yield 'ended before the shift' => [self::shift('09:00', '12:00'), false];
        yield 'starts and ends during the shift' => [self::shift('17:00', '19:00'), true];
        yield 'revoked during the shift' => [self::shift('09:00', null)->revoked('m', self::at('17:30')), true];
        yield 'revoked before the shift' => [self::shift('09:00', '18:00')->revoked('m', self::at('12:00')), false];
        yield 'revoked before it started' => [self::shift('17:00', '19:00')->revoked('m', self::at('16:30')), false];
        yield 'revoked as it starts' => [self::shift('17:00', '19:00')->revoked('m', self::at('17:00')), false];
    }

    #[DataProvider('shifts')]
    public function testItEndsDuringAShiftOnlyWhenItStopsBeforeTheShiftEnds(Delegation $delegation, bool $ending): void
    {
        self::assertSame($ending, $delegation->endsDuring(self::at('16:00'), self::at('20:00')));
    }

    /**
     * @return iterable<string, array{string, string, string, ?string, string}>
     */
    public static function invalid(): iterable
    {
        $rule = ' must be between 1 and 255 bytes, not blank';

        yield 'itself' => ['d1', 'a', 'a', null, 'an account cannot act for itself'];
        yield 'blank id' => ['', 'a', 'b', null, 'the id'.$rule];
        yield 'blank actor' => ['d1', ' ', 'b', null, 'the actor'.$rule];
        yield 'blank subject' => ['d1', 'a', '', null, 'the subject'.$rule];
        yield 'long actor' => ['d1', str_repeat('a', 256), 'b', null, 'the actor'.$rule];
        yield 'blank context' => ['d1', 'a', 'b', '', 'the context'.$rule];
    }

    #[DataProvider('invalid')]
    public function testItRefusesABrokenForm(string $id, string $actor, string $subject, ?string $context, string $reason): void
    {
        $this->expectExceptionObject(InvalidDelegation::because($reason));

        Delegation::until($id, DelegationKind::Assistant, $actor, $subject, [], self::at('16:00'), null, 'm', self::at('09:00'), $context);
    }

    public function testAnIdentifierOf255BytesIsAccepted(): void
    {
        self::assertSame(str_repeat('a', 255), Delegation::until('d1', DelegationKind::Assistant, str_repeat('a', 255), 'b', [], self::at('16:00'), null, 'm', self::at('09:00'))->actorId);
    }

    public function testItRefusesABlankGrantorOrRevoker(): void
    {
        try {
            Delegation::until('d1', DelegationKind::Assistant, 'a', 'b', [], self::at('16:00'), null, '', self::at('09:00'));
            self::fail('A blank grantor was accepted.');
        } catch (InvalidDelegation $invalidDelegation) {
            self::assertSame('The delegation is invalid: the grantor must be between 1 and 255 bytes, not blank.', $invalidDelegation->getMessage());
        }

        $this->expectExceptionObject(InvalidDelegation::because('the revoker must be between 1 and 255 bytes, not blank'));
        self::shift('16:00', null)->revoked('', self::at('17:00'));
    }

    public function testItRefusesAnEndThatDoesNotComeAfterTheStart(): void
    {
        $this->expectExceptionObject(InvalidDelegation::because('the end does not come after the start'));

        self::shift('16:00', '16:00');
    }

    public function testItRefusesARightThatIsNotADottedName(): void
    {
        $this->expectException(InvalidDelegation::class);

        Delegation::until('d1', DelegationKind::Assistant, 'a', 'b', ['Orders.View'], self::at('16:00'), null, 'm', self::at('09:00'));
    }

    private static function shift(string $start, ?string $end): Delegation
    {
        return Delegation::until('d-'.$start, DelegationKind::Assistant, 'camille', 'desk', ['tickets.sell'], self::at($start), null === $end ? null : self::at($end), 'manager', self::at('08:00'));
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-12T'.$time.':00Z');
    }
}
