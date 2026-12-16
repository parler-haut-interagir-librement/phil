<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use DateTimeImmutable;
use Phil\Invitations\Acceptance;
use Phil\Invitations\AcceptOutcome;
use Phil\Invitations\Contract\InvitationStoreInterface;
use Phil\Invitations\Grant;
use Phil\Invitations\Invitation;
use Phil\Invitations\InvitationKind;
use Phil\Invitations\Tests\Unit\Fixture\Invitations;
use PHPUnit\Framework\TestCase;

/**
 * The contract every store keeps, run on each of them.
 */
abstract class InvitationStoreTestCase extends TestCase
{
    protected const string ID_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected const string ID_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected const string ID_C = 'cccccccccccccccccccccccccccccccc';

    abstract protected function store(): InvitationStoreInterface;

    public function testAnInvitationIsFoundByItsIdentifierAndItsLink(): void
    {
        $store = $this->store();
        $invitation = new Invitation(
            self::ID_A,
            InvitationKind::Shared,
            'course:intro',
            'member-1',
            new Grant('learner', ['cohort-1', 'cohort-2']),
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-08 10:00:00'),
            null,
            25,
            ['example.org', 'school.example'],
        );
        $store->add($invitation, 'link-a');

        self::assertEquals($invitation, $store->get(self::ID_A));
        self::assertEquals($invitation, $store->findByLink(['other', 'link-a']));
        self::assertNull($store->findByLink(['other']));
        self::assertNull($store->get(self::ID_B));

        $personal = Invitations::make(id: self::ID_B);
        $store->add($personal, 'link-b');
        self::assertEquals($personal, $store->get(self::ID_B));
    }

    public function testThePersonalInvitationsAreFoundByAddressNewestFirst(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, created: '2026-12-01 10:00:00'), 'link-a');
        $store->add(Invitations::make(id: self::ID_B, created: '2026-12-02 10:00:00'), 'link-b');
        $store->add(Invitations::make(id: self::ID_C, scope: 'course:other', created: '2026-12-03 10:00:00'), 'link-c');

        self::assertSame([self::ID_B, self::ID_A], $this->ids($store->findByAddress('course:intro', ['x', Invitations::HASH], 10)));
        self::assertSame([self::ID_B], $this->ids($store->findByAddress('course:intro', [Invitations::HASH], 1)));
        self::assertSame([], $store->findByAddress('course:intro', ['x'], 10));
    }

    public function testTheSameCreationMomentOrdersByIdentifier(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');
        $store->add(Invitations::make(id: self::ID_C), 'link-c');
        $store->add(Invitations::make(id: self::ID_B), 'link-b');

        self::assertSame([self::ID_C, self::ID_B, self::ID_A], $this->ids($store->sentBy('member-1', 10)));
    }

    public function testThreeInvitationsAreListedNewestFirstWhateverTheOrderTheyWereAdded(): void
    {
        $store = $this->store();
        $created = ['a' => '2026-12-01 10:00:00', 'b' => '2026-12-03 10:00:00', 'c' => '2026-12-02 10:00:00'];
        $ids = [
            'member-1' => ['b' => 'b1', 'c' => 'c1', 'a' => 'a1'],
            'member-2' => ['a' => 'a2', 'b' => 'b2', 'c' => 'c2'],
            'member-3' => ['c' => 'c3', 'a' => 'a3', 'b' => 'b3'],
        ];

        foreach ($ids as $inviter => $added) {
            foreach ($added as $letter => $suffix) {
                $id = str_repeat($letter, 30).substr($suffix, 1).'0';
                $store->add(Invitations::make(id: $id, inviter: $inviter, created: $created[$letter], expires: '2026-12-31'), 'link-'.$id);
            }

            self::assertSame(
                [str_repeat('b', 30).substr($added['b'], 1).'0', str_repeat('c', 30).substr($added['c'], 1).'0', str_repeat('a', 30).substr($added['a'], 1).'0'],
                $this->ids($store->sentBy($inviter, 10)),
            );
        }
    }

    public function testAPersonalInvitationIsAcceptedOnce(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $now = new DateTimeImmutable('2026-12-02 10:00:00');

        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['link-a'], 'member-2', $now));
        self::assertSame(AcceptOutcome::AlreadyAccepted, $store->accept(self::ID_A, ['link-a'], 'member-2', $now));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-3', $now));
        self::assertSame(1, $store->get(self::ID_A)?->uses);
        self::assertEquals([new Acceptance(self::ID_A, 'member-2', $now)], $store->acceptances(self::ID_A, 10));
        self::assertEquals(new Acceptance(self::ID_A, 'member-2', $now), $store->acceptanceOf(self::ID_A, 'member-2'));
        self::assertNull($store->acceptanceOf(self::ID_A, 'member-3'));
    }

    public function testASharedInvitationCountsItsUsesUpToItsLimit(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 3), 'link-a');

        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['link-a'], 'member-9', new DateTimeImmutable('2026-12-02 09:00:00')));
        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['link-a'], 'member-3', new DateTimeImmutable('2026-12-02 10:00:00')));
        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02 10:00:00')));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-4', new DateTimeImmutable('2026-12-02 11:00:00')));
        self::assertSame(AcceptOutcome::AlreadyAccepted, $store->accept(self::ID_A, ['link-a'], 'member-3', new DateTimeImmutable('2026-12-09 11:00:00')));
        self::assertSame(3, $store->get(self::ID_A)?->uses);
        self::assertSame(['member-9', 'member-2', 'member-3'], array_map(static fn (Acceptance $acceptance): string => $acceptance->member, $store->acceptances(self::ID_A, 10)));
        self::assertCount(1, $store->acceptances(self::ID_A, 1));
    }

    public function testAnEndedInvitationIsNotAccepted(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, revoked: '2026-12-01 11:00:00'), 'link-a');
        $store->add(Invitations::make(id: self::ID_B, declined: '2026-12-01 11:00:00'), 'link-b');
        $store->add(Invitations::make(id: self::ID_C), 'link-c');

        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_B, ['link-b'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_C, ['link-c'], 'member-2', new DateTimeImmutable('2026-12-08 10:00:00')));
        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_C, ['link-c'], 'member-2', new DateTimeImmutable('2026-12-08 09:59:59')));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept('dddddddddddddddddddddddddddddddd', ['link-d'], 'member-2', new DateTimeImmutable('2026-12-02')));
        self::assertSame([], $store->acceptances(self::ID_A, 10));
    }

    public function testOnlyTheCurrentLinkAcceptsOrDeclines(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 3), 'link-a');
        $store->add(Invitations::make(id: self::ID_B), 'link-b');

        $now = new DateTimeImmutable('2026-12-02 10:00:00');

        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['other', 'link-a'], 'member-2', $now));
        $store->replaceLink(self::ID_A, 'link-a2', new DateTimeImmutable('2026-12-20'), 3);
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-3', $now));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-a'], 'member-2', $now));
        self::assertSame(AcceptOutcome::Unavailable, $store->accept(self::ID_A, ['link-b'], 'member-3', $now));
        self::assertSame(1, $store->get(self::ID_A)?->uses);
        self::assertSame(AcceptOutcome::AlreadyAccepted, $store->accept(self::ID_A, ['link-a2'], 'member-2', $now));
        self::assertSame(AcceptOutcome::Accepted, $store->accept(self::ID_A, ['link-a2'], 'member-3', $now));

        $store->replaceLink(self::ID_B, 'link-b2', new DateTimeImmutable('2026-12-20'), 3);
        self::assertFalse($store->decline(self::ID_B, ['link-b'], $now));
        self::assertFalse($store->decline(self::ID_B, ['link-a2'], $now));
        self::assertNull($store->get(self::ID_B)?->declinedAt);
        self::assertTrue($store->decline(self::ID_B, ['other', 'link-b2'], $now));
    }

    public function testAPendingPersonalInvitationIsDeclinedOnce(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');
        $store->add(Invitations::make(id: self::ID_B, kind: InvitationKind::Shared, maxUses: 3), 'link-b');
        $store->add(Invitations::make(id: self::ID_C, uses: 1), 'link-c');

        $now = new DateTimeImmutable('2026-12-02 10:00:00');

        self::assertFalse($store->decline(self::ID_A, ['link-a'], new DateTimeImmutable('2026-12-08 10:00:00')));
        self::assertTrue($store->decline(self::ID_A, ['link-a'], $now));
        self::assertFalse($store->decline(self::ID_A, ['link-a'], $now));
        self::assertEquals($now, $store->get(self::ID_A)?->declinedAt);
        self::assertFalse($store->decline(self::ID_B, ['link-b'], $now));
        self::assertFalse($store->decline(self::ID_C, ['link-c'], $now));
        self::assertFalse($store->decline('dddddddddddddddddddddddddddddddd', ['link-d'], $now));
    }

    public function testARevokedInvitationIsNotDeclined(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, revoked: '2026-12-01 11:00:00'), 'link-a');

        self::assertFalse($store->decline(self::ID_A, ['link-a'], new DateTimeImmutable('2026-12-02')));
    }

    public function testAnInvitationIsRevokedOnce(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $now = new DateTimeImmutable('2026-12-02 10:00:00');

        self::assertTrue($store->revoke(self::ID_A, $now));
        self::assertFalse($store->revoke(self::ID_A, new DateTimeImmutable('2026-12-03')));
        self::assertEquals($now, $store->get(self::ID_A)?->revokedAt);
        self::assertFalse($store->revoke(self::ID_B, $now));
    }

    public function testALinkIsReplacedUpToTheLimit(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $expiry = new DateTimeImmutable('2026-12-20 10:00:00');

        self::assertTrue($store->replaceLink(self::ID_A, 'link-a2', $expiry, 2));
        self::assertNull($store->findByLink(['link-a']));
        self::assertSame(self::ID_A, $store->findByLink(['link-a2'])?->id);
        self::assertEquals($expiry, $store->get(self::ID_A)?->expiresAt);
        self::assertSame(1, $store->get(self::ID_A)?->resends);
        self::assertTrue($store->replaceLink(self::ID_A, 'link-a3', $expiry, 2));
        self::assertFalse($store->replaceLink(self::ID_A, 'link-a4', $expiry, 2));
        self::assertSame(self::ID_A, $store->findByLink(['link-a3'])?->id);
        self::assertFalse($store->replaceLink(self::ID_B, 'link-b', $expiry, 2));
    }

    public function testAUsedRevokedOrDeclinedInvitationKeepsItsLink(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, uses: 1), 'link-a');
        $store->add(Invitations::make(id: self::ID_B, revoked: '2026-12-01 11:00:00'), 'link-b');
        $store->add(Invitations::make(id: self::ID_C, declined: '2026-12-01 11:00:00'), 'link-c');

        $expiry = new DateTimeImmutable('2026-12-20 10:00:00');

        self::assertFalse($store->replaceLink(self::ID_A, 'new-a', $expiry, 3));
        self::assertFalse($store->replaceLink(self::ID_B, 'new-b', $expiry, 3));
        self::assertFalse($store->replaceLink(self::ID_C, 'new-c', $expiry, 3));
        self::assertSame(self::ID_A, $store->findByLink(['link-a'])?->id);
    }

    public function testASharedLinkWithUsesLeftIsReplaced(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, maxUses: 3, uses: 2), 'link-a');

        self::assertTrue($store->replaceLink(self::ID_A, 'new-a', new DateTimeImmutable('2026-12-20'), 3));
    }

    public function testThePendingAndCreatedInvitationsOfAnInviterAreCounted(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, created: '2026-12-01 10:00:00'), 'link-a');
        $store->add(Invitations::make(id: self::ID_B, created: '2026-12-02 10:00:00', revoked: '2026-12-02 11:00:00'), 'link-b');
        $store->add(Invitations::make(id: self::ID_C, kind: InvitationKind::Shared, created: '2026-12-03 10:00:00', expires: '2026-12-10 10:00:00', maxUses: 2, uses: 1), 'link-c');
        $store->add(Invitations::make(id: 'dddddddddddddddddddddddddddddddd', created: '2026-12-03 10:00:00', uses: 1), 'link-d');
        $store->add(Invitations::make(id: 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee', created: '2026-12-03 10:00:00', declined: '2026-12-03 11:00:00'), 'link-e');
        $store->add(Invitations::make(id: 'ffffffffffffffffffffffffffffffff', inviter: 'member-9'), 'link-f');

        self::assertSame(2, $store->countPending('member-1', new DateTimeImmutable('2026-12-04')));
        self::assertSame(1, $store->countPending('member-1', new DateTimeImmutable('2026-12-08 10:00:00')));
        self::assertSame(5, $store->countCreatedSince('member-1', new DateTimeImmutable('2026-12-01 09:59:59')));
        self::assertSame(4, $store->countCreatedSince('member-1', new DateTimeImmutable('2026-12-01 10:00:00')));
        self::assertSame(0, $store->countCreatedSince('member-1', new DateTimeImmutable('2026-12-04')));
        self::assertSame(1, $store->countPending('member-9', new DateTimeImmutable('2026-12-04')));
        self::assertSame(0, $store->countPending('member-0', new DateTimeImmutable('2026-12-04')));
    }

    public function testTheInvitationsOfAnInviterAreListedNewestFirst(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_B, created: '2026-12-01 10:00:00'), 'link-b');
        $store->add(Invitations::make(id: self::ID_A, created: '2026-12-02 10:00:00'), 'link-a');
        $store->add(Invitations::make(id: self::ID_C, inviter: 'member-9'), 'link-c');

        self::assertSame([self::ID_A, self::ID_B], $this->ids($store->sentBy('member-1', 10)));
        self::assertSame([self::ID_A], $this->ids($store->sentBy('member-1', 1)));
        self::assertSame([], $store->sentBy('member-0', 10));
    }

    public function testTheEndedInvitationsArePurged(): void
    {
        $store = $this->store();
        $store->add(Invitations::make(id: self::ID_A, kind: InvitationKind::Shared, expires: '2026-12-05 10:00:00', maxUses: 3), 'link-a');
        $store->accept(self::ID_A, ['link-a'], 'member-2', new DateTimeImmutable('2026-12-02'));
        $store->add(Invitations::make(id: self::ID_B, expires: '2026-12-20', revoked: '2026-12-02 10:00:00'), 'link-b');
        $store->add(Invitations::make(id: self::ID_C, expires: '2026-12-20', declined: '2026-12-02 10:00:00'), 'link-c');
        $store->add(Invitations::make(id: 'dddddddddddddddddddddddddddddddd', expires: '2026-12-20'), 'link-d');
        $store->accept('dddddddddddddddddddddddddddddddd', ['link-d'], 'member-3', new DateTimeImmutable('2026-12-02'));

        self::assertSame(0, $store->purge(new DateTimeImmutable('2026-12-02 10:00:00')));
        self::assertSame(2, $store->purge(new DateTimeImmutable('2026-12-05 10:00:00')));
        self::assertSame(self::ID_A, $store->get(self::ID_A)?->id);
        self::assertSame(1, $store->purge(new DateTimeImmutable('2026-12-05 10:00:01')));
        self::assertNull($store->get(self::ID_A));
        self::assertNull($store->get(self::ID_B));
        self::assertNull($store->get(self::ID_C));
        self::assertNull($store->findByLink(['link-a']));
        self::assertSame([], $store->acceptances(self::ID_A, 10));
        self::assertNull($store->acceptanceOf(self::ID_A, 'member-2'));
        self::assertCount(1, $store->acceptances('dddddddddddddddddddddddddddddddd', 10));
        self::assertSame('dddddddddddddddddddddddddddddddd', $store->findByLink(['link-d'])?->id);
    }

    /**
     * @param list<Invitation> $invitations
     *
     * @return list<string>
     */
    private function ids(array $invitations): array
    {
        return array_map(static fn (Invitation $invitation): string => $invitation->id, $invitations);
    }
}
