<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit;

use Phil\OwnershipTransfer\Event\OwnershipTransferred;
use Phil\OwnershipTransfer\Event\TransferCancelled;
use Phil\OwnershipTransfer\Event\TransferDeclined;
use Phil\OwnershipTransfer\Event\TransferExpired;
use Phil\OwnershipTransfer\Event\TransferOffered;
use Phil\OwnershipTransfer\Exception\InvalidTransfer;
use Phil\OwnershipTransfer\Exception\NotAllowed;
use Phil\OwnershipTransfer\Exception\NotOwner;
use Phil\OwnershipTransfer\Exception\OfferLimitReached;
use Phil\OwnershipTransfer\Exception\RecipientRefused;
use Phil\OwnershipTransfer\Exception\RoleRefused;
use Phil\OwnershipTransfer\Exception\TransferNotFound;
use Phil\OwnershipTransfer\Exception\TransferNotPending;
use Phil\OwnershipTransfer\Exception\TransferPending;
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Tests\Unit\Fixture\FailingRegistry;
use Phil\OwnershipTransfer\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\OwnershipTransfer\Tests\Unit\Fixture\RecordingTransaction;
use Phil\OwnershipTransfer\Tests\Unit\Fixture\RefusingPolicy;
use Phil\OwnershipTransfer\Transfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(OwnershipTransfers::class)]
#[CoversClass(InvalidTransfer::class)]
#[CoversClass(NotAllowed::class)]
#[CoversClass(NotOwner::class)]
#[CoversClass(OfferLimitReached::class)]
#[CoversClass(RecipientRefused::class)]
#[CoversClass(RoleRefused::class)]
#[CoversClass(TransferNotFound::class)]
#[CoversClass(TransferNotPending::class)]
#[CoversClass(TransferPending::class)]
final class OwnershipTransfersTest extends TestCase
{
    private MockClock $clock;

    private InMemoryOwnershipTransferStore $store;

    private InMemoryOwnerRegistry $owners;

    private RecordingDispatcher $events;

    private OwnershipTransfers $transfers;

    private ResourceRef $group;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00', 'UTC');
        $this->store = new InMemoryOwnershipTransferStore();
        $this->owners = new InMemoryOwnerRegistry();
        $this->events = new RecordingDispatcher();
        $this->transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, $this->events, new NamedAdministrators(['admin']));
        $this->group = new ResourceRef('group', 'g1');
        $this->owners->own($this->group, 'ana');
    }

    public function testAnOfferWaitsForTheRecipientForSevenDays(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob', 'editor');

        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $offer->id);
        self::assertSame($this->group, $offer->resource);
        self::assertSame('ana', $offer->from);
        self::assertSame('bob', $offer->to);
        self::assertSame('editor', $offer->keptRole);
        self::assertSame(Status::Pending, $offer->status);
        self::assertEquals($this->clock->now(), $offer->offeredAt);
        self::assertEquals($this->clock->now()->modify('+7 days'), $offer->expiresAt);
        self::assertNull($offer->settledAt);
        self::assertNull($offer->settledBy);
        self::assertNull($offer->reason);
        self::assertSame($offer, $this->store->find($offer->id));
        self::assertSame($offer, $this->transfers->find($offer->id));
        self::assertSame($offer, $this->transfers->pendingFor($this->group));
        self::assertSame([$offer], $this->transfers->offersTo('bob'));
        self::assertSame([$offer], $this->transfers->offersFrom('ana'));
        self::assertSame('ana', $this->owners->ownerOf($this->group));
        self::assertEquals([new TransferOffered($offer->id, 'group:g1')], $this->events->events);
    }

    public function testAnOfferNeedsNoRoleNorDispatcher(): void
    {
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock);

        $offer = $transfers->offer($this->group, 'ana', 'bob');
        $accepted = $transfers->accept($offer->id, 'bob');

        self::assertNull($accepted->keptRole);
        self::assertSame('bob', $this->owners->ownerOf($this->group));
        self::assertNull($this->owners->roleOf($this->group, 'ana'));
    }

    public function testTheApplicationChoosesTheLifetime(): void
    {
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, null, 'PT1H');

        $offer = $transfers->offer($this->group, 'ana', 'bob');

        self::assertEquals($this->clock->now()->modify('+1 hour'), $offer->expiresAt);
    }

    public function testTheLongestLifetimeIsThirtyDays(): void
    {
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, null, 'P30D');

        self::assertEquals($this->clock->now()->modify('+30 days'), $transfers->offer($this->group, 'ana', 'bob')->expiresAt);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lifetimes(): iterable
    {
        yield 'not a duration' => ['seven days', 'The lifetime of an offer is an ISO 8601 duration, such as "P7D".'];
        yield 'under an hour' => ['PT59M59S', 'The lifetime of an offer is from one hour to thirty days.'];
        yield 'over thirty days' => ['P30DT1S', 'The lifetime of an offer is from one hour to thirty days.'];
    }

    #[DataProvider('lifetimes')]
    public function testALifetimeOutOfBoundsIsRefused(string $lifetime, string $message): void
    {
        $this->expectExceptionObject(InvalidTransfer::because($message));

        new OwnershipTransfers($this->store, $this->owners, $this->clock, null, null, $lifetime);
    }

    public function testOnlyTheOwnerOffers(): void
    {
        $this->expectExceptionObject(NotOwner::of('bob', 'group:g1'));

        $this->transfers->offer($this->group, 'bob', 'cleo');
    }

    public function testAResourceWithoutOwnerIsNotOffered(): void
    {
        $this->expectException(NotOwner::class);

        $this->transfers->offer(new ResourceRef('group', 'orphan'), 'ana', 'bob');
    }

    public function testNobodyOffersToThemselves(): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('A member does not transfer a resource to itself.'));

        $this->transfers->offer($this->group, 'ana', 'ana');
    }

    public function testTheRoleKeptIsOneThePolicyAllows(): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('The former owner may not keep the role "owner".'));

        $this->transfers->offer($this->group, 'ana', 'bob', 'owner');
    }

    public function testAMalformedRoleIsRefused(): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('A role is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.'));

        $this->transfers->offer($this->group, 'ana', 'bob', 'Editor');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedMembers(): iterable
    {
        yield 'owner' => ['ana@example.com', 'bob'];
        // Checked before ownership: a member who owns nothing still hears that the recipient is malformed.
        yield 'recipient' => ['cleo', ''];
    }

    #[DataProvider('malformedMembers')]
    public function testAMalformedMemberIsRefused(string $owner, string $recipient): void
    {
        $this->expectException(InvalidTransfer::class);

        $this->transfers->offer($this->group, $owner, $recipient);
    }

    public function testAResourceIsOfferedToOneMemberAtATime(): void
    {
        $this->transfers->offer($this->group, 'ana', 'bob');

        $this->expectExceptionObject(TransferPending::for('group:g1'));

        $this->transfers->offer($this->group, 'ana', 'cleo');
    }

    public function testTheOfferOfAFormerOwnerMakesWayForTheNewOwners(): void
    {
        $stale = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->owners->own($this->group, 'cleo');

        $offer = $this->transfers->offer($this->group, 'cleo', 'dan');

        self::assertSame($offer, $this->transfers->pendingFor($this->group));
        self::assertSame(Status::Cancelled, $this->store->find($stale->id)?->status);
        self::assertNull($this->store->find($stale->id)->settledBy);
        self::assertEquals(new TransferCancelled($stale->id, 'group:g1'), $this->events->events[1]);
    }

    public function testAnExpiredOfferMakesWayForANewOne(): void
    {
        $first = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify('+7 days');

        $second = $this->transfers->offer($this->group, 'ana', 'cleo');

        $expired = $this->store->find($first->id);
        self::assertInstanceOf(Transfer::class, $expired);
        self::assertSame(Status::Expired, $expired->status);
        self::assertNull($expired->settledBy);
        self::assertEquals($this->clock->now(), $expired->settledAt);
        self::assertSame($second, $this->transfers->pendingFor($this->group));
        self::assertEquals([
            new TransferOffered($first->id, 'group:g1'),
            new TransferExpired($first->id, 'group:g1'),
            new TransferOffered($second->id, 'group:g1'),
        ], $this->events->events);
    }

    public function testThePolicyMayRefuseTheRecipient(): void
    {
        $policy = new RefusingPolicy();
        $policy->refused = ['bob'];

        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, $policy);

        $this->expectExceptionObject(RecipientRefused::for('bob', 'group:g1'));

        $transfers->offer($this->group, 'ana', 'bob');
    }

    public function testARecipientHasFiftyOffersWaitingAtMost(): void
    {
        for ($i = 1; $i < OwnershipTransfers::MAX_PENDING_OFFERS; ++$i) {
            $resource = new ResourceRef('page', (string) $i);
            $this->owners->own($resource, 'ana');
            $this->transfers->offer($resource, 'ana', 'bob');
        }

        $last = new ResourceRef('page', 'last');
        $this->owners->own($last, 'ana');
        $this->transfers->offer($last, 'ana', 'bob');
        self::assertCount(50, $this->transfers->offersTo('bob'));

        $this->expectExceptionObject(OfferLimitReached::for('bob', 50));

        $this->transfers->offer($this->group, 'ana', 'bob');
    }

    public function testExpiredOffersLeaveRoomForNewOnes(): void
    {
        for ($i = 1; $i <= OwnershipTransfers::MAX_PENDING_OFFERS; ++$i) {
            $resource = new ResourceRef('page', (string) $i);
            $this->owners->own($resource, 'ana');
            $this->transfers->offer($resource, 'ana', 'bob');
        }

        $this->clock->modify('+7 days');

        self::assertSame(Status::Pending, $this->transfers->offer($this->group, 'ana', 'bob')->status);
    }

    public function testTheRecipientAcceptsAndTheResourceChangesHands(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob', 'viewer');
        $this->clock->modify('+1 day');

        $accepted = $this->transfers->accept($offer->id, 'bob');

        self::assertSame(Status::Accepted, $accepted->status);
        self::assertSame('bob', $accepted->settledBy);
        self::assertEquals($this->clock->now(), $accepted->settledAt);
        self::assertSame($accepted, $this->store->find($offer->id));
        self::assertSame('bob', $this->owners->ownerOf($this->group));
        self::assertSame('viewer', $this->owners->roleOf($this->group, 'ana'));
        self::assertNull($this->transfers->pendingFor($this->group));
        self::assertSame([], $this->transfers->offersTo('bob'));
        self::assertEquals(new OwnershipTransferred($offer->id, 'group:g1', false), $this->events->events[1]);
        self::assertCount(2, $this->events->events);
    }

    public function testOnlyTheRecipientAccepts(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        try {
            $this->transfers->accept($offer->id, 'ana');
            self::fail('The owner accepted its own offer.');
        } catch (NotAllowed $notAllowed) {
            self::assertEquals(NotAllowed::for('ana'), $notAllowed);
        }

        self::assertSame('ana', $this->owners->ownerOf($this->group));
        self::assertSame($offer, $this->transfers->pendingFor($this->group));
    }

    public function testAnUnknownTransferIsNotFound(): void
    {
        $this->expectExceptionObject(TransferNotFound::for('01JEZZZZZZZZZZZZZZZZZZZZZZ'));

        $this->transfers->accept('01JEZZZZZZZZZZZZZZZZZZZZZZ', 'bob');
    }

    public function testAMalformedTransferIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);

        $this->transfers->accept('not-a-ulid', 'bob');
    }

    public function testAMalformedMemberIsRefusedBeforeTheStoreIsRead(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $this->expectException(InvalidTransfer::class);

        $this->transfers->decline($offer->id, "bob\n");
    }

    public function testAnExpiredOfferIsNotAccepted(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify('+7 days');

        try {
            $this->transfers->accept($offer->id, 'bob');
            self::fail('An expired offer was accepted.');
        } catch (TransferNotPending $transferNotPending) {
            self::assertEquals(TransferNotPending::for($offer->id), $transferNotPending);
        }

        self::assertSame('ana', $this->owners->ownerOf($this->group));
        self::assertSame(Status::Expired, $this->store->find($offer->id)?->status);
        self::assertEquals(new TransferExpired($offer->id, 'group:g1'), $this->events->events[1]);
    }

    public function testAnOfferIsAcceptedOnce(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->transfers->accept($offer->id, 'bob');

        try {
            $this->transfers->accept($offer->id, 'bob');
            self::fail('An offer was accepted twice.');
        } catch (TransferNotPending) {
        }

        self::assertSame(Status::Accepted, $this->store->find($offer->id)?->status);
        self::assertCount(2, $this->events->events);
    }

    public function testAnOfferWhoseMakerNoLongerOwnsTheResourceIsCancelled(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->owners->own($this->group, 'cleo');

        try {
            $this->transfers->accept($offer->id, 'bob');
            self::fail('A stale offer was accepted.');
        } catch (TransferNotPending) {
        }

        $cancelled = $this->store->find($offer->id);
        self::assertSame(Status::Cancelled, $cancelled?->status);
        self::assertNull($cancelled->settledBy);
        self::assertSame('cleo', $this->owners->ownerOf($this->group));
        self::assertEquals(new TransferCancelled($offer->id, 'group:g1'), $this->events->events[1]);
    }

    public function testThePolicyIsAskedAgainOnAcceptance(): void
    {
        $policy = new RefusingPolicy();
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, $policy);
        $offer = $transfers->offer($this->group, 'ana', 'bob');
        $policy->refused = ['bob'];

        try {
            $transfers->accept($offer->id, 'bob');
            self::fail('A refused recipient accepted.');
        } catch (RecipientRefused $recipientRefused) {
            self::assertEquals(RecipientRefused::for('bob', 'group:g1'), $recipientRefused);
        }

        self::assertSame('ana', $this->owners->ownerOf($this->group));
        self::assertSame($offer, $transfers->pendingFor($this->group));
    }

    public function testARoleWithdrawnWhileTheOfferWaitedIsNotGiven(): void
    {
        $policy = new RefusingPolicy();
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, $this->events, $policy);
        $offer = $transfers->offer($this->group, 'ana', 'bob', 'editor');
        $policy->refusedRoles = ['editor'];

        try {
            $transfers->accept($offer->id, 'bob');
            self::fail('A role withdrawn was given.');
        } catch (RoleRefused $roleRefused) {
            self::assertSame('The former owner may no longer keep the role "editor" on "group:g1".', $roleRefused->getMessage());
        }

        self::assertSame('ana', $this->owners->ownerOf($this->group));
        self::assertSame($offer, $transfers->pendingFor($this->group));
        self::assertCount(1, $this->events->events);

        $policy->refusedRoles = [];
        $transfers->accept($offer->id, 'bob');

        self::assertSame('editor', $this->owners->roleOf($this->group, 'ana'));
    }

    public function testAnOfferWithoutARoleIsAcceptedWhateverTheRolesAllowed(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, new NamedAdministrators([], []));

        self::assertSame(Status::Accepted, $transfers->accept($offer->id, 'bob')->status);
    }

    public function testNothingIsRecordedWhenTheRegistryFails(): void
    {
        $transfers = new OwnershipTransfers($this->store, new FailingRegistry(), $this->clock, $this->events);
        $offer = $transfers->offer($this->group, 'ana', 'bob');

        try {
            $transfers->accept($offer->id, 'bob');
            self::fail('The registry did not fail.');
        } catch (RuntimeException) {
        }

        self::assertSame($offer, $this->store->find($offer->id));
        self::assertCount(1, $this->events->events);
    }

    public function testTheRecipientDeclines(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $declined = $this->transfers->decline($offer->id, 'bob');

        self::assertSame(Status::Declined, $declined->status);
        self::assertSame('bob', $declined->settledBy);
        self::assertEquals($this->clock->now(), $declined->settledAt);
        self::assertSame($declined, $this->store->find($offer->id));
        self::assertSame('ana', $this->owners->ownerOf($this->group));
        self::assertEquals(new TransferDeclined($offer->id, 'group:g1'), $this->events->events[1]);
    }

    public function testOnlyTheRecipientDeclines(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $this->expectExceptionObject(NotAllowed::for('cleo'));

        $this->transfers->decline($offer->id, 'cleo');
    }

    public function testTheOwnerCancels(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $cancelled = $this->transfers->cancel($offer->id, 'ana');

        self::assertSame(Status::Cancelled, $cancelled->status);
        self::assertSame('ana', $cancelled->settledBy);
        self::assertSame($cancelled, $this->store->find($offer->id));
        self::assertEquals(new TransferCancelled($offer->id, 'group:g1'), $this->events->events[1]);
        self::assertSame(Status::Pending, $this->transfers->offer($this->group, 'ana', 'cleo')->status);
    }

    public function testOnlyTheOneWhoOfferedCancels(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $this->expectExceptionObject(NotAllowed::for('bob'));

        $this->transfers->cancel($offer->id, 'bob');
    }

    public function testAnAdministratorForcesATransferAndSaysWhy(): void
    {
        $forced = $this->transfers->force($this->group, 'admin', 'bob', "  The owner left the school.\n", 'viewer');

        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $forced->id);
        self::assertSame(Status::Forced, $forced->status);
        self::assertSame('ana', $forced->from);
        self::assertSame('bob', $forced->to);
        self::assertSame('viewer', $forced->keptRole);
        self::assertEquals($this->clock->now(), $forced->offeredAt);
        self::assertNull($forced->expiresAt);
        self::assertEquals($this->clock->now(), $forced->settledAt);
        self::assertSame('admin', $forced->settledBy);
        self::assertSame('The owner left the school.', $forced->reason);
        self::assertSame($forced, $this->store->find($forced->id));
        self::assertSame('bob', $this->owners->ownerOf($this->group));
        self::assertSame('viewer', $this->owners->roleOf($this->group, 'ana'));
        self::assertEquals([new OwnershipTransferred($forced->id, 'group:g1', true)], $this->events->events);
    }

    public function testAForcedTransferCancelsTheWaitingOffer(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $forced = $this->transfers->force($this->group, 'admin', 'cleo', 'Request 12');

        $cancelled = $this->store->find($offer->id);
        self::assertSame(Status::Cancelled, $cancelled?->status);
        self::assertNull($cancelled->settledBy);
        self::assertSame('cleo', $this->owners->ownerOf($this->group));
        self::assertEquals([
            new TransferOffered($offer->id, 'group:g1'),
            new OwnershipTransferred($forced->id, 'group:g1', true),
            new TransferCancelled($offer->id, 'group:g1'),
        ], $this->events->events);
    }

    public function testAForcedTransferIsOnRecordBeforeAListenerFails(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->events->failOn = TransferCancelled::class;

        try {
            $this->transfers->force($this->group, 'admin', 'cleo', 'Request 12');
            self::fail('The listener did not fail.');
        } catch (RuntimeException) {
        }

        [$cancelled, $forced] = $this->transfers->historyOf($this->group);
        self::assertSame([$offer->id, Status::Cancelled], [$cancelled->id, $cancelled->status]);
        self::assertSame([Status::Forced, 'admin', 'Request 12'], [$forced->status, $forced->settledBy, $forced->reason]);
        self::assertContainsEquals(new OwnershipTransferred($forced->id, 'group:g1', true), $this->events->events);
    }

    /**
     * The offer is ended in the store already: nothing would send its event again.
     *
     * @param class-string $event
     */
    #[DataProvider('offersEndedByForce')]
    public function testTheEventOfTheOfferEndedIsSentEvenWhenAListenerOfTheTransferFails(string $elapsed, string $event): void
    {
        $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify($elapsed);
        $this->events->failOn = OwnershipTransferred::class;

        try {
            $this->transfers->force($this->group, 'admin', 'cleo', 'Request 12');
            self::fail('The listener did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The listener failed.', $runtimeException->getMessage());
        }

        self::assertSame([TransferOffered::class, OwnershipTransferred::class, $event], array_map(get_class(...), $this->events->events));
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function offersEndedByForce(): iterable
    {
        yield 'an offer that waited' => ['+1 day', TransferCancelled::class];
        yield 'an offer expired' => ['+8 days', TransferExpired::class];
    }

    /**
     * What the transaction may undo is written inside it; the events, which cannot be, leave after it.
     */
    public function testAResourceMovesAndIsRecordedInOneTransaction(): void
    {
        $look = fn (): array => [
            $this->owners->ownerOf($this->group),
            array_map(static fn (Transfer $transfer): Status => $transfer->status, $this->store->historyOf($this->group, 10, 0)),
            \count($this->events->events),
        ];
        $transaction = new RecordingTransaction($look);
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, $this->events, new NamedAdministrators(['admin']), transaction: $transaction);

        $transfers->accept($transfers->offer($this->group, 'ana', 'bob')->id, 'bob');

        self::assertSame([['ana', [Status::Pending], 1], ['bob', [Status::Accepted], 1]], $transaction->seen);

        $transaction->seen = [];
        $transfers->offer($this->group, 'bob', 'dan');
        $transfers->force($this->group, 'admin', 'cleo', 'Request 12');

        self::assertSame([
            ['bob', [Status::Accepted, Status::Pending], 3],
            ['cleo', [Status::Accepted, Status::Cancelled, Status::Forced], 3],
        ], $transaction->seen);
        self::assertCount(5, $this->events->events);
    }

    public function testAnOfferThatCannotBeAcceptedEndsOutsideTheTransaction(): void
    {
        $transaction = new RecordingTransaction(static fn (): null => null);
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, transaction: $transaction);
        $offer = $transfers->offer($this->group, 'ana', 'bob');
        $this->owners->own($this->group, 'cleo');

        try {
            $transfers->accept($offer->id, 'bob');
            self::fail('A stale offer was accepted.');
        } catch (TransferNotPending) {
        }

        self::assertSame(Status::Cancelled, $this->store->find($offer->id)?->status);
        self::assertSame([], $transaction->seen);
    }

    public function testAForcedTransferEndsAnExpiredOfferAsExpired(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify('+8 days');

        $this->transfers->force($this->group, 'admin', 'cleo', 'Request 12');

        self::assertSame(Status::Expired, $this->store->find($offer->id)?->status);
        self::assertEquals(new TransferExpired($offer->id, 'group:g1'), $this->events->events[2]);
    }

    public function testAnAdministratorGivesAResourceWithoutOwner(): void
    {
        $orphan = new ResourceRef('order', '7');

        $forced = $this->transfers->force($orphan, 'admin', 'bob', 'Bought at the door', 'editor');

        self::assertNull($forced->from);
        self::assertNull($forced->keptRole);
        self::assertSame('bob', $this->owners->ownerOf($orphan));
    }

    public function testAForcedTransferNeedsNoDispatcher(): void
    {
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, new NamedAdministrators(['admin']));

        self::assertSame(Status::Forced, $transfers->force($this->group, 'admin', 'bob', 'Request 12')->status);
        self::assertSame([], $this->events->events);
    }

    public function testReadsGiveAHundredTransfersByDefault(): void
    {
        for ($i = 1; $i <= 101; ++$i) {
            $this->store->save(new Transfer(\sprintf('01JE%022d', $i), new ResourceRef('page', (string) $i), 'cleo', 'dan', null, Status::Pending, $this->clock->now(), $this->clock->now()->modify('+1 day')));
            $this->store->save(new Transfer(\sprintf('02JE%022d', $i), $this->group, 'ana', 'bob', null, Status::Declined, $this->clock->now(), $this->clock->now()->modify('+1 day')));
        }

        self::assertCount(100, $this->transfers->offersTo('dan'));
        self::assertCount(100, $this->transfers->offersFrom('cleo'));
        self::assertCount(100, $this->transfers->historyOf($this->group));
    }

    public function testOffersStillWaitingAreGivenAsAList(): void
    {
        $expired = new Transfer('01JE0000000000000000000001', new ResourceRef('page', '1'), 'cleo', 'dan', null, Status::Pending, $this->clock->now()->modify('-8 days'), $this->clock->now()->modify('-1 day'));
        $waiting = new Transfer('01JE0000000000000000000002', new ResourceRef('page', '2'), 'cleo', 'dan', null, Status::Pending, $this->clock->now(), $this->clock->now()->modify('+1 day'));
        $this->store->save($expired);
        $this->store->save($waiting);

        self::assertSame([$waiting], $this->transfers->offersTo('dan'));
        self::assertSame([$waiting], $this->transfers->offersFrom('cleo'));
    }

    /**
     * Offers whose time ran out, that no scheduled task has ended yet.
     */
    public function testExpiredOffersNeverHideTheOnesThatWait(): void
    {
        $this->saveOffers(OwnershipTransfers::MAX_PAGE, 'cleo', 'dan', '-8 days', '-1 day');
        $waiting = new Transfer('02JE0000000000000000000001', new ResourceRef('page', 'waiting'), 'cleo', 'dan', null, Status::Pending, $this->clock->now(), $this->clock->now()->modify('+1 day'));
        $this->store->save($waiting);

        self::assertSame([$waiting], $this->transfers->offersTo('dan'));
        self::assertSame([$waiting], $this->transfers->offersFrom('cleo'));
    }

    public function testExpiredOffersNeverLiftTheLimitOfARecipient(): void
    {
        $this->saveOffers(OwnershipTransfers::MAX_PAGE, 'cleo', 'bob', '-8 days', '-1 day');
        $this->saveOffers(OwnershipTransfers::MAX_PENDING_OFFERS, 'dan', 'bob', '-1 day', '+1 day', '02JE');

        $this->expectExceptionObject(OfferLimitReached::for('bob', 50));

        $this->transfers->offer($this->group, 'ana', 'bob');
    }

    private function saveOffers(int $count, string $from, string $to, string $offered, string $expires, string $prefix = '01JE'): void
    {
        for ($i = 1; $i <= $count; ++$i) {
            $this->store->save(new Transfer(\sprintf('%s%022d', $prefix, $i), new ResourceRef('page', $prefix.$i), $from, $to, null, Status::Pending, $this->clock->now()->modify($offered), $this->clock->now()->modify($expires)));
        }
    }

    public function testOnlyThoseThePolicyNamesForce(): void
    {
        $this->expectExceptionObject(NotAllowed::for('bob'));

        $this->transfers->force($this->group, 'bob', 'bob', 'Mine now');
    }

    public function testNobodyForcesByDefault(): void
    {
        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock);

        $this->expectException(NotAllowed::class);

        $transfers->force($this->group, 'admin', 'bob', 'Request 12');
    }

    public function testAForcedTransferGoesToSomeoneElse(): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('The recipient already owns the resource.'));

        $this->transfers->force($this->group, 'admin', 'ana', 'Request 12');
    }

    public function testAForcedTransferAsksThePolicyAboutTheRecipient(): void
    {
        $policy = new RefusingPolicy();
        $policy->refused = ['bob'];

        $transfers = new OwnershipTransfers($this->store, $this->owners, $this->clock, null, $policy);

        $this->expectExceptionObject(RecipientRefused::for('bob', 'group:g1'));

        $transfers->force($this->group, 'admin', 'bob', 'Request 12');
    }

    public function testAForcedTransferChecksItsRole(): void
    {
        $this->expectException(InvalidTransfer::class);

        $this->transfers->force($this->group, 'admin', 'bob', 'Request 12', 'owner');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function malformedForces(): iterable
    {
        yield 'administrator' => ['', 'bob', 'Request 12'];
        yield 'recipient' => ['admin', 'bob@example.com', 'Request 12'];
        yield 'reason' => ['admin', 'bob', '   '];
    }

    #[DataProvider('malformedForces')]
    public function testAMalformedForceIsRefusedBeforeAnythingMoves(string $administrator, string $recipient, string $reason): void
    {
        try {
            $this->transfers->force($this->group, $administrator, $recipient, $reason);
            self::fail('A malformed transfer was forced.');
        } catch (InvalidTransfer) {
        }

        self::assertSame('ana', $this->owners->ownerOf($this->group));
    }

    public function testNothingIsRecordedWhenTheRegistryFailsAForcedTransfer(): void
    {
        $transfers = new OwnershipTransfers($this->store, new FailingRegistry(), $this->clock, $this->events, new NamedAdministrators(['admin']));
        $offer = $transfers->offer($this->group, 'ana', 'bob');

        try {
            $transfers->force($this->group, 'admin', 'cleo', 'Request 12');
            self::fail('The registry did not fail.');
        } catch (RuntimeException) {
        }

        self::assertSame($offer, $this->store->pendingFor($this->group));
        self::assertCount(1, $this->events->events);
    }

    public function testExpireEndsTheOffersWhoseTimeRanOut(): void
    {
        $page = new ResourceRef('page', 'p');
        $this->owners->own($page, 'ana');
        $first = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify('+1 day');
        $second = $this->transfers->offer($page, 'ana', 'cleo');
        $this->clock->modify('+6 days');

        self::assertSame(1, $this->transfers->expire());
        self::assertSame(Status::Expired, $this->store->find($first->id)?->status);
        self::assertSame(Status::Pending, $this->store->find($second->id)?->status);
        self::assertEquals(new TransferExpired($first->id, 'group:g1'), $this->events->events[2]);

        $this->clock->modify('+1 day');
        self::assertSame(1, $this->transfers->expire(1));
        self::assertSame(0, $this->transfers->expire());
    }

    public function testExpireReadsOnePageAtATime(): void
    {
        $page = new ResourceRef('page', 'p');
        $this->owners->own($page, 'ana');
        $this->transfers->offer($this->group, 'ana', 'bob');
        $this->transfers->offer($page, 'ana', 'bob');

        $this->clock->modify('+7 days');

        self::assertSame(1, $this->transfers->expire(1));
        self::assertSame(1, $this->transfers->expire(1));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function badLimits(): iterable
    {
        yield 'zero' => [0];
        yield 'over the page' => [1001];
    }

    #[DataProvider('badLimits')]
    public function testALimitOutOfBoundsIsRefused(int $limit): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('A limit is from 1 to 1000.'));

        $this->transfers->expire($limit);
    }

    public function testTheLargestPageIsAThousand(): void
    {
        self::assertSame([], $this->transfers->offersTo('bob', 1000));
        self::assertSame([], $this->transfers->offersFrom('ana', 1000));
        self::assertSame([], $this->transfers->historyOf($this->group, 1000));
    }

    public function testOffersAreReadOnePageAtATime(): void
    {
        $page = new ResourceRef('page', 'p');
        $this->owners->own($page, 'ana');
        $first = $this->transfers->offer($this->group, 'ana', 'bob');
        $second = $this->transfers->offer($page, 'ana', 'bob');

        self::assertSame([$first], $this->transfers->offersTo('bob', 1));
        self::assertSame([$first], $this->transfers->offersFrom('ana', 1));
        self::assertSame([$first, $second], $this->transfers->offersFrom('ana'));
    }

    public function testExpiredOffersAreNotShown(): void
    {
        $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify('+7 days');

        self::assertNull($this->transfers->pendingFor($this->group));
        self::assertSame([], $this->transfers->offersTo('bob'));
        self::assertSame([], $this->transfers->offersFrom('ana'));
    }

    public function testFindChecksTheIdentifier(): void
    {
        self::assertNull($this->transfers->find('01JEZZZZZZZZZZZZZZZZZZZZZZ'));

        $this->expectException(InvalidTransfer::class);

        $this->transfers->find('01jezzzzzzzzzzzzzzzzzzzzzz');
    }

    public function testTheHistoryShowsEachOwner(): void
    {
        $declined = $this->transfers->decline($this->transfers->offer($this->group, 'ana', 'bob')->id, 'bob');
        $accepted = $this->transfers->accept($this->transfers->offer($this->group, 'ana', 'cleo')->id, 'cleo');
        $forced = $this->transfers->force($this->group, 'admin', 'dan', 'Request 12');

        self::assertSame([$declined, $accepted, $forced], $this->transfers->historyOf($this->group));
        self::assertSame([$accepted], $this->transfers->historyOf($this->group, 1, 1));
        self::assertSame([$forced], $this->transfers->historyOf($this->group, 100, 2));
    }

    public function testANegativeOffsetIsRefused(): void
    {
        $this->expectExceptionObject(InvalidTransfer::because('An offset is zero or more.'));

        $this->transfers->historyOf($this->group, 10, -1);
    }

    public function testTheExportHoldsTheMembersTransfers(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        self::assertSame([$offer->toArray()], $this->transfers->exportOf('bob'));
        self::assertSame([], $this->transfers->exportOf('cleo'));
    }

    public function testForgettingAMemberCancelsItsOffersAndTakesItsNameOff(): void
    {
        $page = new ResourceRef('page', 'p');
        $this->owners->own($page, 'bob');
        $toBob = $this->transfers->offer($this->group, 'ana', 'bob');
        $fromBob = $this->transfers->offer($page, 'bob', 'cleo');

        $this->transfers->forgetMember('bob');

        $first = $this->store->find($toBob->id);
        $second = $this->store->find($fromBob->id);
        self::assertSame(Status::Cancelled, $first?->status);
        self::assertSame('ana', $first->from);
        self::assertNull($first->to);
        self::assertSame(Status::Cancelled, $second?->status);
        self::assertNull($second->from);
        self::assertSame('cleo', $second->to);
        self::assertSame([], $this->transfers->exportOf('bob'));
        self::assertEquals([
            new TransferOffered($toBob->id, 'group:g1'),
            new TransferOffered($fromBob->id, 'page:p'),
            new TransferCancelled($fromBob->id, 'page:p'),
            new TransferCancelled($toBob->id, 'group:g1'),
        ], $this->events->events);
    }

    public function testForgettingAMemberRecordsAnOfferWhoseTimeRanOutAsExpired(): void
    {
        $page = new ResourceRef('page', 'p');
        $this->owners->own($page, 'ana');
        $old = $this->transfers->offer($this->group, 'ana', 'bob');
        $this->clock->modify('+1 second');
        $recent = $this->transfers->offer($page, 'ana', 'bob');
        $this->clock->modify('+7 days -1 second');

        $this->transfers->forgetMember('bob');

        self::assertSame(Status::Expired, $this->store->find($old->id)?->status);
        self::assertSame(Status::Cancelled, $this->store->find($recent->id)?->status);
        self::assertContainsEquals(new TransferExpired($old->id, 'group:g1'), $this->events->events);
        self::assertContainsEquals(new TransferCancelled($recent->id, 'page:p'), $this->events->events);
        self::assertCount(4, $this->events->events);
    }

    public function testForgettingAMemberEndsMoreThanOnePageOfOffers(): void
    {
        for ($i = 1; $i <= 1001; ++$i) {
            $this->store->save(new Transfer(\sprintf('01JE%022d', $i), new ResourceRef('page', (string) $i), 'bob', 'ana', null, Status::Pending, $this->clock->now(), $this->clock->now()->modify('+1 day')));
        }

        $this->transfers->forgetMember('bob');

        self::assertNull($this->store->pendingFor(new ResourceRef('page', '1001')));
        self::assertSame([], $this->store->pendingTo('ana', 2000));
    }

    public function testForgettingAMalformedMemberIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);

        $this->transfers->forgetMember('bob@example.com');
    }

    public function testForgettingAResourceRemovesItsTransfers(): void
    {
        $offer = $this->transfers->offer($this->group, 'ana', 'bob');

        $this->transfers->forgetResource($this->group);

        self::assertNull($this->store->find($offer->id));
        self::assertSame([], $this->transfers->historyOf($this->group));
    }
}
