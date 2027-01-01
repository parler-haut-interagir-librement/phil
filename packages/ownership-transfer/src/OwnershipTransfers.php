<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

use DateInterval;
use DateTimeImmutable;
use Exception;
use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface;
use Phil\OwnershipTransfer\Contract\TransactionInterface;
use Phil\OwnershipTransfer\Contract\TransferPolicyInterface;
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
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Hands a resource — a page, a course, a group, an order — from its owner to another member.
 *
 * A transfer is an offer the recipient accepts before it expires, never imposed on them: the owner offers, the
 * recipient accepts or declines, the owner may cancel while it waits. The former owner may keep a role on the resource,
 * such as `editor`. Only an administrator the policy names moves a resource without an offer, and says why. Every
 * transfer is kept once it ended, so the history of a resource shows each owner it had and how it changed hands.
 *
 * The library never keeps ownership itself: the application's owner registry says who owns a resource and moves it.
 * Asking the owner to authenticate again before an offer, telling the former owner, redirecting the old addresses and
 * writing the audit trail belong to the application, on the events. The service holds no state between calls: one
 * instance serves every request of a worker.
 */
final readonly class OwnershipTransfers
{
    /** How long an offer waits for its answer, unless the application chooses otherwise. */
    public const string DEFAULT_LIFETIME = 'P7D';

    /** The shortest lifetime an application may choose. */
    public const string MIN_LIFETIME = 'PT1H';

    /** The longest lifetime an application may choose. */
    public const string MAX_LIFETIME = 'P30D';

    /** The most offers waiting for one recipient's answer. */
    public const int MAX_PENDING_OFFERS = 50;

    /** The most transfers one read gives. */
    public const int MAX_PAGE = 1000;

    private TransferPolicyInterface $policy;

    private DateInterval $lifetime;

    /**
     * @param string                $lifetime    how long an offer waits for its answer, an ISO 8601 duration from one hour to thirty days
     * @param ?TransactionInterface $transaction what keeps the registry's write and the store's together; null runs them one after the other
     *
     * @throws InvalidTransfer when the lifetime is not such a duration
     */
    public function __construct(
        private OwnershipTransferStoreInterface $store,
        private OwnerRegistryInterface $owners,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?TransferPolicyInterface $policy = null,
        string $lifetime = self::DEFAULT_LIFETIME,
        private ?TransactionInterface $transaction = null,
    ) {
        $this->policy = $policy ?? new NamedAdministrators();
        $this->lifetime = $this->lifetime($lifetime);
    }

    /**
     * Offers the resource to the recipient, who accepts or declines it before it expires. An offer a former owner left
     * waiting on the resource is cancelled.
     *
     * @param string      $owner    the member who owns the resource and offers it
     * @param string|null $keptRole the role the owner keeps on the resource once it changed hands, null for none
     *
     * @throws InvalidTransfer   when an identifier or the role is malformed, the role is not one the policy allows, or
     *                           the recipient is the owner
     * @throws NotOwner          when the member does not own the resource
     * @throws TransferPending   when the owner already offered the resource to someone
     * @throws RecipientRefused  when the policy refuses the recipient
     * @throws OfferLimitReached when the recipient has `MAX_PENDING_OFFERS` offers waiting already
     */
    public function offer(ResourceRef $resource, string $owner, string $recipient, ?string $keptRole = null): Transfer
    {
        Identifier::member($owner);
        Identifier::member($recipient);
        $this->checkRole($resource, $keptRole);

        if ($owner === $recipient) {
            throw InvalidTransfer::because('A member does not transfer a resource to itself.');
        }

        if ($owner !== $this->owners->ownerOf($resource)) {
            throw NotOwner::of($owner, $resource->key());
        }

        $now = $this->clock->now();
        $pending = $this->store->pendingFor($resource);

        if ($pending instanceof Transfer) {
            $waiting = $pending->isPendingAt($now);

            if ($waiting && $owner === $pending->from) {
                throw TransferPending::for($resource->key());
            }

            $this->settle($pending, $waiting ? Status::Cancelled : Status::Expired, null);
        }

        if (!$this->policy->mayReceive($resource, $recipient)) {
            throw RecipientRefused::for($recipient, $resource->key());
        }

        if (\count($this->offersTo($recipient, self::MAX_PENDING_OFFERS)) >= self::MAX_PENDING_OFFERS) {
            throw OfferLimitReached::for($recipient, self::MAX_PENDING_OFFERS);
        }

        $transfer = new Transfer(new Ulid()->toBase32(), $resource, $owner, $recipient, $keptRole, Status::Pending, $now, $now->add($this->lifetime));
        $this->store->save($transfer);
        $this->events?->dispatch(new TransferOffered($transfer->id, $resource->key()));

        return $transfer;
    }

    /**
     * The recipient accepts the offer: the resource changes hands, and the former owner keeps the role offered.
     *
     * @throws TransferNotFound   when no transfer has this identifier
     * @throws NotAllowed         when the member is not the recipient
     * @throws TransferNotPending when the offer no longer waits, or the one who made it no longer owns the resource
     * @throws RecipientRefused   when the policy now refuses the recipient; the offer still waits
     * @throws RoleRefused        when the policy no longer allows the role offered; the offer still waits
     */
    public function accept(string $transfer, string $member): Transfer
    {
        $offer = $this->pending($transfer, $member, true);

        if ($offer->from !== $this->owners->ownerOf($offer->resource)) {
            $this->settle($offer, Status::Cancelled, null);

            throw TransferNotPending::for($offer->id);
        }

        if (!$this->policy->mayReceive($offer->resource, $member)) {
            throw RecipientRefused::for($member, $offer->resource->key());
        }

        if (null !== $offer->keptRole && !$this->policy->mayKeep($offer->resource, $offer->keptRole)) {
            throw RoleRefused::for($offer->keptRole, $offer->resource->key());
        }

        $accepted = $offer->settled(Status::Accepted, $this->clock->now(), $member);
        $this->together(function () use ($offer, $member, $accepted): void {
            $this->owners->transfer($offer->resource, $offer->from, $member, $offer->keptRole);
            $this->store->save($accepted);
        });
        $this->announce($accepted);

        return $accepted;
    }

    /**
     * The recipient declines the offer; the resource stays with its owner.
     *
     * @throws TransferNotFound   when no transfer has this identifier
     * @throws NotAllowed         when the member is not the recipient
     * @throws TransferNotPending when the offer no longer waits
     */
    public function decline(string $transfer, string $member): Transfer
    {
        return $this->settle($this->pending($transfer, $member, true), Status::Declined, $member);
    }

    /**
     * The one who made the offer withdraws it.
     *
     * @throws TransferNotFound   when no transfer has this identifier
     * @throws NotAllowed         when the member did not make the offer
     * @throws TransferNotPending when the offer no longer waits
     */
    public function cancel(string $transfer, string $member): Transfer
    {
        return $this->settle($this->pending($transfer, $member, false), Status::Cancelled, $member);
    }

    /**
     * An administrator moves the resource to the recipient without an offer, and says why. A resource without an owner
     * may be given this way. An offer waiting on the resource is cancelled. The transfer, with the administrator and the
     * reason, is on record before any listener is told.
     *
     * @param string|null $keptRole the role the former owner keeps, null for none; ignored when the resource had no owner
     *
     * @throws InvalidTransfer  when an identifier, the role or the reason is malformed, the role is not one the policy
     *                          allows, or the recipient already owns the resource
     * @throws NotAllowed       when the policy does not let the member force a transfer
     * @throws RecipientRefused when the policy refuses the recipient
     */
    public function force(ResourceRef $resource, string $administrator, string $recipient, string $reason, ?string $keptRole = null): Transfer
    {
        Identifier::member($administrator);
        Identifier::member($recipient);
        $reason = Identifier::reason($reason);
        $this->checkRole($resource, $keptRole);

        if (!$this->policy->mayForce($administrator, $resource)) {
            throw NotAllowed::for($administrator);
        }

        $from = $this->owners->ownerOf($resource);

        if ($recipient === $from) {
            throw InvalidTransfer::because('The recipient already owns the resource.');
        }

        if (!$this->policy->mayReceive($resource, $recipient)) {
            throw RecipientRefused::for($recipient, $resource->key());
        }

        $keptRole = null === $from ? null : $keptRole;
        $now = $this->clock->now();
        $transfer = new Transfer(new Ulid()->toBase32(), $resource, $from, $recipient, $keptRole, Status::Forced, $now, null, $now, $administrator, $reason);
        $pending = $this->store->pendingFor($resource);
        $ended = $pending?->settled($pending->isPendingAt($now) ? Status::Cancelled : Status::Expired, $now, null);

        $this->together(function () use ($transfer, $recipient, $ended): void {
            $this->owners->transfer($transfer->resource, $transfer->from, $recipient, $transfer->keptRole);
            $this->store->save($transfer);

            if ($ended instanceof Transfer) {
                $this->store->save($ended);
            }
        });

        try {
            $this->announce($transfer);
        } finally {
            if ($ended instanceof Transfer) {
                $this->announce($ended);
            }
        }

        return $transfer;
    }

    /**
     * Ends the offers whose time ran out, the earliest first, for a scheduled task; an offer is never answered once
     * expired, whether or not this ran.
     *
     * @return int how many offers expired
     */
    public function expire(int $limit = self::MAX_PAGE): int
    {
        $expired = $this->store->pendingExpiredAt($this->clock->now(), $this->page($limit));

        foreach ($expired as $transfer) {
            $this->settle($transfer, Status::Expired, null);
        }

        return \count($expired);
    }

    public function find(string $transfer): ?Transfer
    {
        return $this->store->find(Identifier::transfer($transfer));
    }

    /**
     * The offer waiting on the resource, if there is one and it has not expired.
     */
    public function pendingFor(ResourceRef $resource): ?Transfer
    {
        $pending = $this->store->pendingFor($resource);

        return $pending instanceof Transfer && $pending->isPendingAt($this->clock->now()) ? $pending : null;
    }

    /**
     * The offers waiting for the member's answer, the oldest first.
     *
     * @return list<Transfer>
     */
    public function offersTo(string $member, int $limit = 100): array
    {
        return $this->store->waitingTo(Identifier::member($member), $this->clock->now(), $this->page($limit));
    }

    /**
     * The offers the member made that still wait, the oldest first.
     *
     * @return list<Transfer>
     */
    public function offersFrom(string $member, int $limit = 100): array
    {
        return $this->store->waitingFrom(Identifier::member($member), $this->clock->now(), $this->page($limit));
    }

    /**
     * Every transfer of the resource, in the order they were offered: its owners and how it changed hands.
     *
     * @return list<Transfer>
     */
    public function historyOf(ResourceRef $resource, int $limit = 100, int $offset = 0): array
    {
        if ($offset < 0) {
            throw InvalidTransfer::because('An offset is zero or more.');
        }

        return $this->store->historyOf($resource, $this->page($limit), $offset);
    }

    /**
     * Every transfer the member gave, received or settled, as plain values, for the export of its data.
     *
     * @return list<array{id: string, resource: string, from: ?string, to: ?string, kept_role: ?string, status: string, offered_at: string, expires_at: ?string, settled_at: ?string, settled_by: ?string, reason: ?string}>
     */
    public function exportOf(string $member): array
    {
        return array_map(static fn (Transfer $transfer): array => $transfer->toArray(), $this->store->involving(Identifier::member($member)));
    }

    /**
     * Forgets a member: the offers it made or received are cancelled, or expired when their time ran out, then its name
     * is taken off every transfer. The transfers stay, so the history of each resource keeps its dates and statuses.
     */
    public function forgetMember(string $member): void
    {
        Identifier::member($member);
        $now = $this->clock->now();

        // Each pass ends the offers it read, so the next one reads the following ones until none is left.
        while ([] !== $offers = [...$this->store->pendingFrom($member, self::MAX_PAGE), ...$this->store->pendingTo($member, self::MAX_PAGE)]) {
            foreach ($offers as $transfer) {
                $this->settle($transfer, $transfer->isPendingAt($now) ? Status::Cancelled : Status::Expired, null);
            }
        }

        $this->store->forgetMember($member);
    }

    /**
     * Forgets a resource the application deleted: every transfer of it is removed.
     */
    public function forgetResource(ResourceRef $resource): void
    {
        $this->store->forgetResource($resource);
    }

    private function lifetime(string $lifetime): DateInterval
    {
        try {
            $interval = new DateInterval($lifetime);
        } catch (Exception) {
            throw InvalidTransfer::because('The lifetime of an offer is an ISO 8601 duration, such as "P7D".');
        }

        $start = new DateTimeImmutable('2000-01-01 00:00:00');
        $end = $start->add($interval);

        if ($end < $start->add(new DateInterval(self::MIN_LIFETIME)) || $end > $start->add(new DateInterval(self::MAX_LIFETIME))) {
            throw InvalidTransfer::because('The lifetime of an offer is from one hour to thirty days.');
        }

        return $interval;
    }

    private function page(int $limit): int
    {
        if ($limit < 1 || $limit > self::MAX_PAGE) {
            throw InvalidTransfer::because(\sprintf('A limit is from 1 to %d.', self::MAX_PAGE));
        }

        return $limit;
    }

    private function checkRole(ResourceRef $resource, ?string $role): void
    {
        if (null !== $role && !$this->policy->mayKeep($resource, Identifier::name($role, 'A role'))) {
            throw InvalidTransfer::because(\sprintf('The former owner may not keep the role "%s".', $role));
        }
    }

    /**
     * The offer that still waits, answered by its recipient or withdrawn by the one who made it. An offer found expired
     * is ended on the way.
     */
    private function pending(string $transfer, string $member, bool $recipient): Transfer
    {
        Identifier::member($member);
        $offer = $this->store->find(Identifier::transfer($transfer));

        if (!$offer instanceof Transfer) {
            throw TransferNotFound::for($transfer);
        }

        if ($member !== ($recipient ? $offer->to : $offer->from)) {
            throw NotAllowed::for($member);
        }

        if (!$offer->isPendingAt($this->clock->now())) {
            if (Status::Pending === $offer->status) {
                $this->settle($offer, Status::Expired, null);
            }

            throw TransferNotPending::for($offer->id);
        }

        return $offer;
    }

    /**
     * Moving a resource and recording it, in one transaction when the application gave one. No event is sent from here:
     * a listener would act on what may still be undone.
     *
     * @param callable(): void $work
     */
    private function together(callable $work): void
    {
        if ($this->transaction instanceof TransactionInterface) {
            $this->transaction->run($work);
        } else {
            $work();
        }
    }

    private function settle(Transfer $transfer, Status $status, ?string $by): Transfer
    {
        $settled = $transfer->settled($status, $this->clock->now(), $by);
        $this->store->save($settled);
        $this->announce($settled);

        return $settled;
    }

    private function announce(Transfer $settled): void
    {
        $resource = $settled->resource->key();
        $this->events?->dispatch(match ($settled->status) {
            Status::Declined => new TransferDeclined($settled->id, $resource),
            Status::Expired => new TransferExpired($settled->id, $resource),
            Status::Accepted, Status::Forced => new OwnershipTransferred($settled->id, $resource, Status::Forced === $settled->status),
            default => new TransferCancelled($settled->id, $resource),
        });
    }
}
