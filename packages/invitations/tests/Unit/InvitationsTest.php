<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Acceptance;
use Phil\Invitations\AcceptedInvitation;
use Phil\Invitations\Acceptor;
use Phil\Invitations\AddressHasher;
use Phil\Invitations\EmailAddress;
use Phil\Invitations\Exception\AcceptanceRefused;
use Phil\Invitations\Exception\AlreadyInvited;
use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\Exception\QuotaExceeded;
use Phil\Invitations\Exception\UnknownInvitation;
use Phil\Invitations\Grant;
use Phil\Invitations\InMemoryInvitationStore;
use Phil\Invitations\Invitation;
use Phil\Invitations\InvitationKind;
use Phil\Invitations\InvitationPolicy;
use Phil\Invitations\Invitations;
use Phil\Invitations\InvitationStatus;
use Phil\Invitations\OpenedInvitation;
use Phil\Invitations\Refusal;
use Phil\Invitations\Tests\Unit\Fixture\LimitRecordingStore;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Invitations::class)]
#[CoversClass(Acceptor::class)]
#[CoversClass(Acceptance::class)]
#[CoversClass(AcceptedInvitation::class)]
#[CoversClass(OpenedInvitation::class)]
#[CoversClass(AcceptanceRefused::class)]
#[CoversClass(AlreadyInvited::class)]
#[CoversClass(QuotaExceeded::class)]
#[CoversClass(UnknownInvitation::class)]
#[CoversClass(Refusal::class)]
final class InvitationsTest extends TestCase
{
    private const string KEY = 'k1-0123456789abcdef0123456789abcdef';

    private MockClock $clock;

    private InMemoryInvitationStore $store;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 10:00:00', 'UTC');
        $this->store = new InMemoryInvitationStore();
    }

    public function testAPersonalInvitationKeepsOnlyTheHashOfItsAddress(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'Ada@Example.org', new Grant('learner', ['cohort-1']));
        $invitation = $issued->invitation;

        self::assertSame(InvitationKind::Personal, $invitation->kind);
        self::assertSame('course:intro', $invitation->scope);
        self::assertSame('member-1', $invitation->inviter);
        self::assertSame('learner', $invitation->grant->role);
        self::assertSame(new AddressHasher(new TokenHasher(self::KEY))->hash(EmailAddress::of('ada@example.org')), $invitation->addressHash);
        self::assertSame('2026-12-08 10:00:00', $invitation->expiresAt->format('Y-m-d H:i:s'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $invitation->id);
        self::assertSame('https://club.example/join?token='.$issued->token, $issued->url->toString());
        self::assertEquals($invitation, $this->store->get($invitation->id));
        // The address, in any case, never its letters alone: a hexadecimal id or hash may hold "ada".
        self::assertStringNotContainsStringIgnoringCase('ada@example.org', serialize($this->store->get($invitation->id)));
    }

    public function testTheValidityIsChosenPerInvitation(): void
    {
        self::assertSame('2026-12-02 10:00:00', $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org', validity: 'P1D')->invitation->expiresAt->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-03 10:00:00', $this->invitations()->share('course:intro', 'member-1', validity: 'P2D')->invitation->expiresAt->format('Y-m-d H:i:s'));
    }

    public function testTheLinkOpensWithoutSpendingAUse(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
        $opened = $this->invitations()->open($issued->token);

        self::assertInstanceOf(OpenedInvitation::class, $opened);
        self::assertSame(InvitationStatus::Pending, $opened->status);
        self::assertSame(0, $this->invitations()->invitation($issued->invitation->id)->uses);

        $this->clock->modify('+7 days');
        self::assertSame(InvitationStatus::Expired, $this->invitations()->open($issued->token)?->status);
    }

    public function testAMalformedOrUnknownLinkOpensNothing(): void
    {
        self::assertNull($this->invitations()->open('not a token'));
        self::assertNull($this->invitations()->open(str_repeat('A', 43)));
    }

    public function testThePersonWithTheVerifiedAddressAccepts(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org', new Grant('learner'));
        $this->clock->modify('+1 hour');
        $accepted = $this->invitations()->accept($issued->token, new Acceptor('member-2', 'ADA@example.org'));

        self::assertTrue($accepted->isNew);
        self::assertSame('learner', $accepted->grant()->role);
        self::assertSame('member-2', $accepted->acceptance->member);
        self::assertSame('2026-12-01 11:00:00', $accepted->acceptance->acceptedAt->format('Y-m-d H:i:s'));
        self::assertSame(InvitationStatus::Accepted, $accepted->invitation->statusAt($this->clock->now()));

        $this->clock->modify('+1 hour');
        $again = $this->invitations()->accept($issued->token, new Acceptor('member-2', 'ada@example.org'));
        self::assertFalse($again->isNew);
        self::assertSame('2026-12-01 11:00:00', $again->acceptance->acceptedAt->format('Y-m-d H:i:s'));
        self::assertSame(1, $again->invitation->uses);
    }

    public function testAPersonalInvitationAsksForTheSameVerifiedAddress(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');

        $this->assertRefused(Refusal::AddressRequired, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-2')));
        $this->assertRefused(Refusal::AddressMismatch, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-2', 'bob@example.org')));
        self::assertSame(0, $this->invitations()->invitation($issued->invitation->id)->uses);
    }

    public function testAnInviterDoesNotAcceptTheirOwnInvitation(): void
    {
        $issued = $this->invitations()->share('course:intro', 'member-1');

        $this->assertRefused(Refusal::OwnInvitation, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-1')));
    }

    public function testAnUnknownOrEndedLinkIsRefusedAsEnded(): void
    {
        $this->assertRefused(Refusal::Ended, fn (): AcceptedInvitation => $this->invitations()->accept('bad', new Acceptor('member-2', 'ada@example.org')));
        $this->assertRefused(Refusal::Ended, fn (): AcceptedInvitation => $this->invitations()->accept(str_repeat('A', 43), new Acceptor('member-2', 'ada@example.org')));

        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
        $this->invitations()->revoke($issued->invitation->id);
        $this->assertRefused(Refusal::Ended, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-2', 'ada@example.org')));

        $expired = $this->invitations()->invite('course:intro', 'member-1', 'bob@example.org');
        $this->clock->modify('+7 days');
        $this->assertRefused(Refusal::Ended, fn (): AcceptedInvitation => $this->invitations()->accept($expired->token, new Acceptor('member-3', 'bob@example.org')));
    }

    public function testASharedLinkIsAcceptedUpToItsUses(): void
    {
        $issued = $this->invitations()->share('course:intro', 'member-1', new Grant('learner'), 2);

        self::assertSame(InvitationKind::Shared, $issued->invitation->kind);
        self::assertTrue($this->invitations()->accept($issued->token, new Acceptor('member-2'))->isNew);
        self::assertTrue($this->invitations()->accept($issued->token, new Acceptor('member-3'))->isNew);
        $this->assertRefused(Refusal::Full, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-4')));
        self::assertFalse($this->invitations()->accept($issued->token, new Acceptor('member-2'))->isNew);
        self::assertSame(['member-2', 'member-3'], array_map(static fn (Acceptance $acceptance): string => $acceptance->member, $this->invitations()->acceptances($issued->invitation->id)));
        self::assertCount(1, $this->invitations()->acceptances($issued->invitation->id, 1));
        self::assertCount(1, $this->invitations()->acceptances($issued->invitation->id, 0));
    }

    public function testASharedLinkTakesThePolicysDefaultUses(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(defaultSharedUses: 7));

        self::assertSame(7, $invitations->share('course:intro', 'member-1')->invitation->maxUses);
    }

    public function testASharedLinkRestrictedToDomainsAsksForAVerifiedAddress(): void
    {
        $issued = $this->invitations()->share('course:intro', 'member-1', allowedDomains: ['school.example']);

        $this->assertRefused(Refusal::AddressRequired, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-2')));
        $this->assertRefused(Refusal::DomainNotAllowed, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-2', 'ada@other.example')));
        self::assertTrue($this->invitations()->accept($issued->token, new Acceptor('member-2', 'ada@School.example'))->isNew);
    }

    public function testASharedLinkOpenToEveryDomainTakesAnyAddress(): void
    {
        $issued = $this->invitations()->share('course:intro', 'member-1');

        self::assertTrue($this->invitations()->accept($issued->token, new Acceptor('member-2', 'ada@any.example'))->isNew);
    }

    public function testAnAddressHoldsOnePendingInvitationPerScope(): void
    {
        $first = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');

        try {
            $this->invitations()->invite('course:intro', 'member-5', 'ADA@example.org');
            self::fail('Already invited.');
        } catch (AlreadyInvited $alreadyInvited) {
            self::assertSame($first->invitation->id, $alreadyInvited->invitationId);
            self::assertStringContainsString('pending invitation to "course:intro"', $alreadyInvited->getMessage());
        }

        self::assertSame('course:other', $this->invitations()->invite('course:other', 'member-1', 'ada@example.org')->invitation->scope);
    }

    public function testAnAcceptedAddressIsNotInvitedAgain(): void
    {
        $first = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
        $this->invitations()->accept($first->token, new Acceptor('member-2', 'ada@example.org'));

        $this->expectException(AlreadyInvited::class);
        $this->expectExceptionMessageIsOrContains('already accepted an invitation to "course:intro"');

        $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
    }

    public function testAnEndedInvitationLetsTheAddressBeInvitedAgain(): void
    {
        $first = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
        $this->invitations()->decline($first->token);

        self::assertNotSame($first->invitation->id, $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org')->invitation->id);
    }

    public function testThePendingQuotaHolds(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxPending: 2));
        $invitations->invite('course:intro', 'member-1', 'a@example.org');
        $invitations->share('course:intro', 'member-1');
        self::assertSame(0, $invitations->remainingFor('member-1'));
        self::assertSame(2, $invitations->remainingFor('member-9'));

        try {
            $invitations->invite('course:intro', 'member-1', 'c@example.org');
            self::fail('Quota.');
        } catch (QuotaExceeded $quotaExceeded) {
            self::assertStringContainsString('at most 2 pending invitations', $quotaExceeded->getMessage());
        }

        $this->expectException(QuotaExceeded::class);

        $invitations->share('course:intro', 'member-1');
    }

    public function testTheWindowQuotaHoldsUntilTheWindowPasses(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxPerWindow: 2, windowDuration: 'PT1H'));
        $first = $invitations->invite('course:intro', 'member-1', 'a@example.org');
        $invitations->revoke($first->invitation->id);
        $this->clock->modify('+10 minutes');
        $invitations->invite('course:intro', 'member-1', 'b@example.org');
        self::assertSame(0, $invitations->remainingFor('member-1'));

        try {
            $invitations->invite('course:intro', 'member-1', 'c@example.org');
            self::fail('Quota.');
        } catch (QuotaExceeded $quotaExceeded) {
            self::assertSame('An inviter sends at most 2 invitations per PT1H.', $quotaExceeded->getMessage());
        }

        $this->clock->modify('+49 minutes 59 seconds');
        self::assertSame(0, $invitations->remainingFor('member-1'));
        $this->clock->modify('+1 second');
        self::assertSame(1, $invitations->remainingFor('member-1'));
        $invitations->invite('course:intro', 'member-1', 'c@example.org');
    }

    public function testNothingRemainsPastALimitLowered(): void
    {
        $this->invitations()->share('course:intro', 'member-1');
        $this->invitations()->share('course:intro', 'member-1');

        self::assertSame(0, $this->invitations(new InvitationPolicy(maxPending: 1))->remainingFor('member-1'));
    }

    public function testTheScopeIsCheckedBeforeTheQuota(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxPending: 1));
        $invitations->share('course:intro', 'member-1');

        $this->expectException(InvalidInvitation::class);

        $invitations->invite('bad scope', 'member-1', 'ada@example.org');
    }

    public function testTheInputsAreCheckedBeforeTheQuota(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxPending: 1));
        $invitations->share('course:intro', 'member-1');

        $this->expectException(InvalidInvitation::class);

        $invitations->share('course:intro', 'member-1', maxUses: 0);
    }

    public function testAPersonalInvitationIsDeclinedOnce(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
        $declined = $this->invitations()->decline($issued->token);

        self::assertSame(InvitationStatus::Declined, $declined->statusAt($this->clock->now()));
        $this->assertRefused(Refusal::Ended, fn (): Invitation => $this->invitations()->decline($issued->token));
        $this->assertRefused(Refusal::Ended, fn (): Invitation => $this->invitations()->decline('bad'));
        $this->assertRefused(Refusal::Ended, fn (): AcceptedInvitation => $this->invitations()->accept($issued->token, new Acceptor('member-2', 'ada@example.org')));
    }

    public function testALinkReplacedBeforeTheAcceptanceIsRefused(): void
    {
        $store = new LimitRecordingStore();
        $invitations = new Invitations($store, new TokenHasher(self::KEY), new LinkFormat(Url::fromString('https://club.example/join')), $this->clock);
        $issued = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
        $store->afterFind = static fn (Invitation $found): bool => $store->replaceLink($found->id, 'resent', $found->expiresAt, 3);

        $this->assertRefused(Refusal::Ended, static fn (): AcceptedInvitation => $invitations->accept($issued->token, new Acceptor('member-2', 'ada@example.org')));
        self::assertSame(0, $invitations->invitation($issued->invitation->id)->uses);
        self::assertSame([], $invitations->acceptances($issued->invitation->id));
    }

    public function testAnAcceptanceIsNotConfirmedAgainThroughAReplacedLink(): void
    {
        $store = new LimitRecordingStore();
        $invitations = new Invitations($store, new TokenHasher(self::KEY), new LinkFormat(Url::fromString('https://club.example/join')), $this->clock);
        $issued = $invitations->share('course:intro', 'member-1', maxUses: 2);
        $invitations->accept($issued->token, new Acceptor('member-2'));
        $store->afterFind = static fn (Invitation $found): bool => $store->replaceLink($found->id, 'resent', $found->expiresAt, 3);

        $this->assertRefused(Refusal::Ended, static fn (): AcceptedInvitation => $invitations->accept($issued->token, new Acceptor('member-2')));
    }

    public function testALinkReplacedBeforeTheDeclineIsRefused(): void
    {
        $store = new LimitRecordingStore();
        $invitations = new Invitations($store, new TokenHasher(self::KEY), new LinkFormat(Url::fromString('https://club.example/join')), $this->clock);
        $issued = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
        $store->afterFind = static fn (Invitation $found): bool => $store->replaceLink($found->id, 'resent', $found->expiresAt, 3);

        $this->assertRefused(Refusal::Ended, static fn (): Invitation => $invitations->decline($issued->token));
        self::assertNull($invitations->invitation($issued->invitation->id)->declinedAt);
    }

    public function testAPersonalInvitationIsResentToItsOwnAddressWithAFreshLink(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');
        $this->clock->modify('+8 days');
        $resent = $this->invitations()->resend($issued->invitation->id, 'Ada@example.org');

        self::assertNotSame($issued->token, $resent->token);
        self::assertNull($this->invitations()->open($issued->token));
        self::assertSame(InvitationStatus::Pending, $this->invitations()->open($resent->token)?->status);
        self::assertSame('2026-12-16 10:00:00', $resent->invitation->expiresAt->format('Y-m-d H:i:s'));
        self::assertSame(1, $resent->invitation->resends);
        self::assertSame('2026-12-10 10:00:00', $this->invitations()->resend($issued->invitation->id, 'ada@example.org', 'P1D')->invitation->expiresAt->format('Y-m-d H:i:s'));
    }

    public function testAnExpiredInvitationIsNotResentNextToAnotherOne(): void
    {
        $invitations = $this->invitations();
        $first = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
        $elsewhere = $invitations->invite('course:other', 'member-1', 'ada@example.org');
        $this->clock->modify('+8 days');
        $second = $invitations->invite('course:intro', 'member-1', 'ada@example.org');

        $this->assertAlreadyInvited('This address already holds a pending invitation to "course:intro": resend it instead.', $second->invitation->id, $first->invitation->id);

        $invitations->accept($second->token, new Acceptor('member-2', 'ada@example.org'));

        $this->assertAlreadyInvited('This address already accepted an invitation to "course:intro".', $second->invitation->id, $first->invitation->id);
        self::assertSame(1, $invitations->resend($elsewhere->invitation->id, 'ada@example.org')->invitation->resends);

        $invitations->revoke($second->invitation->id);

        self::assertSame(1, $invitations->resend($first->invitation->id, 'ada@example.org')->invitation->resends);
    }

    public function testAnOlderInvitationSentAgainStopsTheResendOfANewerOne(): void
    {
        $invitations = $this->invitations();
        $older = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
        $this->clock->modify('+8 days');
        $newer = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
        $this->clock->modify('+8 days');
        $invitations->resend($older->invitation->id, 'ada@example.org');

        $this->assertAlreadyInvited('This address already holds a pending invitation to "course:intro": resend it instead.', $older->invitation->id, $newer->invitation->id);
    }

    public function testAnExpiredInvitationSentAgainCountsAmongThePendingOnes(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxPending: 1));
        $expired = $invitations->share('course:intro', 'member-1');
        $this->clock->modify('+8 days');
        $pending = $invitations->share('course:intro', 'member-1');

        try {
            $invitations->resend($expired->invitation->id);
            self::fail('The inviter has as many pending invitations as the policy allows.');
        } catch (QuotaExceeded $quotaExceeded) {
            self::assertSame(QuotaExceeded::pending(1)->getMessage(), $quotaExceeded->getMessage());
        }

        self::assertSame(1, $invitations->resend($pending->invitation->id)->invitation->resends);

        $invitations->revoke($pending->invitation->id);

        self::assertSame(1, $invitations->resend($expired->invitation->id)->invitation->resends);
    }

    public function testAResendIsNotBoundedByTheWindow(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxPerWindow: 1, windowDuration: 'P30D'));
        $issued = $invitations->share('course:intro', 'member-1');
        $this->clock->modify('+8 days');

        self::assertSame(1, $invitations->resend($issued->invitation->id)->invitation->resends);
    }

    public function testAPersonalInvitationIsNotResentElsewhere(): void
    {
        $issued = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');

        foreach ([null, 'bob@example.org'] as $address) {
            try {
                $this->invitations()->resend($issued->invitation->id, $address);
                self::fail('Resent elsewhere.');
            } catch (InvalidInvitation $invalidInvitation) {
                self::assertSame('A personal invitation is sent again to the address it was sent to.', $invalidInvitation->getMessage());
            }
        }
    }

    public function testResendingStopsAtThePolicysLimit(): void
    {
        $invitations = $this->invitations(new InvitationPolicy(maxResends: 1));
        $issued = $invitations->share('course:intro', 'member-1');
        $invitations->resend($issued->invitation->id);

        $this->expectException(QuotaExceeded::class);
        $this->expectExceptionMessageIsOrContains('sent again 1 times at the most');

        $invitations->resend($issued->invitation->id);
    }

    public function testAnInvitationIsRevokedOnce(): void
    {
        $issued = $this->invitations()->share('course:intro', 'member-1');

        self::assertTrue($this->invitations()->revoke($issued->invitation->id));
        self::assertFalse($this->invitations()->revoke($issued->invitation->id));
        self::assertSame(InvitationStatus::Revoked, $this->invitations()->open($issued->token)?->status);
    }

    public function testAnUnknownInvitationIsNamed(): void
    {
        $this->expectException(UnknownInvitation::class);
        $this->expectExceptionMessageIsOrContains('No invitation has the identifier "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa".');

        $this->invitations()->revoke(str_repeat('a', 32));
    }

    public function testAMalformedIdentifierIsRefusedBeforeTheStore(): void
    {
        $this->expectException(InvalidInvitation::class);

        $this->invitations()->invitation('nope');
    }

    public function testTheSentInvitationsAreListedNewestFirstWithinBounds(): void
    {
        $first = $this->invitations()->share('course:intro', 'member-1');
        $this->clock->modify('+1 second');
        $second = $this->invitations()->invite('course:intro', 'member-1', 'ada@example.org');

        self::assertSame([$second->invitation->id, $first->invitation->id], array_map(static fn (Invitation $invitation): string => $invitation->id, $this->invitations()->sentBy('member-1')));
        self::assertCount(1, $this->invitations()->sentBy('member-1', 1));
        self::assertCount(1, $this->invitations()->sentBy('member-1', -5));
        self::assertCount(2, $this->invitations()->sentBy('member-1', 1_000));
    }

    public function testTheListsAreBoundedForTheStore(): void
    {
        $store = new LimitRecordingStore();
        $invitations = new Invitations($store, new TokenHasher(self::KEY), new LinkFormat(Url::fromString('https://club.example/join')), $this->clock);
        $issued = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
        $invitations->resend($issued->invitation->id, 'ada@example.org');
        $invitations->sentBy('member-1');
        $invitations->sentBy('member-1', 101);
        $invitations->sentBy('member-1', 0);
        $invitations->acceptances(str_repeat('a', 32));
        $invitations->acceptances(str_repeat('a', 32), 1_001);
        $invitations->acceptances(str_repeat('a', 32), 0);

        self::assertSame([20, 21, 100, 100, 1, 1000, 1000, 1], $store->limits);
    }

    public function testTheEndedInvitationsArePurgedAfterTheRetention(): void
    {
        $issued = $this->invitations()->share('course:intro', 'member-1', validity: 'P1D');
        $this->clock->modify('+31 days');
        self::assertSame(0, $this->invitations()->purge());
        $this->clock->modify('+1 second');
        self::assertSame(1, $this->invitations()->purge());
        self::assertNull($this->store->get($issued->invitation->id));
        self::assertSame(0, $this->invitations()->purge('P400D'));
    }

    public function testTheRandomizerIsInjected(): void
    {
        $make = fn (): Invitations => new Invitations(new InMemoryInvitationStore(), new TokenHasher(self::KEY), new LinkFormat(Url::fromString('https://club.example/join')), $this->clock, randomizer: new Randomizer(new Xoshiro256StarStar(7)));

        self::assertSame($make()->share('course:intro', 'member-1')->token, $make()->share('course:intro', 'member-1')->token);
    }

    private function invitations(InvitationPolicy $policy = new InvitationPolicy()): Invitations
    {
        return new Invitations($this->store, new TokenHasher(self::KEY), new LinkFormat(Url::fromString('https://club.example/join')), $this->clock, $policy);
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertRefused(Refusal $reason, callable $call): void
    {
        try {
            $call();
            self::fail('Refused: '.$reason->value);
        } catch (AcceptanceRefused $acceptanceRefused) {
            self::assertSame($reason, $acceptanceRefused->reason);
            self::assertSame($reason->explanation(), $acceptanceRefused->getMessage());
        }
    }

    private function assertAlreadyInvited(string $message, string $other, string $resent): void
    {
        try {
            $this->invitations()->resend($resent, 'ada@example.org');
            self::fail('The address holds another invitation.');
        } catch (AlreadyInvited $alreadyInvited) {
            self::assertSame($message, $alreadyInvited->getMessage());
            self::assertSame($other, $alreadyInvited->invitationId);
        }
    }
}
