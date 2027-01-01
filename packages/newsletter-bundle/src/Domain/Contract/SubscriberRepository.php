<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\Site;

/**
 * Where the subscribers and their memberships are kept.
 */
interface SubscriberRepository
{
    public function save(Subscriber $subscriber): void;

    public function get(string $id): ?Subscriber;

    /**
     * The site's subscriber of an address, by `Subscriber::keyOf()`.
     */
    public function byEmail(Site $site, string $emailKey): ?Subscriber;

    public function byExternalId(Site $site, string $externalId): ?Subscriber;

    /**
     * The subscribers the application knows by an external id, on every site.
     *
     * @return list<Subscriber>
     */
    public function withExternalId(string $externalId): array;

    /**
     * Gives an external id to a subscriber who has none; one they have stays.
     */
    public function linkExternalId(string $id, string $externalId): void;

    /**
     * Forgets an external id that awaits a confirmation, whoever the subscriptions are of.
     */
    public function forgetPendingExternalId(string $externalId): void;

    /**
     * Forgets a subscriber, their memberships and the soft bounces counted.
     */
    public function remove(string $id): void;

    /**
     * The transport accepted a message to the subscriber: starts the count of their soft bounces again, and ends their
     * pause if it is over. Nothing else of what is kept changes: they may have left, or been forgotten, meanwhile.
     */
    public function messageAccepted(string $id, DateTimeImmutable $now): void;

    /**
     * Keeps that an address bounced or complained, and nothing else of the subscriber; one who complained stays so.
     */
    public function saveSuppressed(Subscriber $subscriber): void;

    /**
     * Counts a soft bounce, once for a notice however often it is received, even by two processes at once. The count is
     * the store's: a subscriber read before is not saved after.
     *
     * @param ?string $notice what the bounce is about, the same when it is received again; `null` when nothing says it
     *
     * @return ?int the soft bounces of the subscriber since the last message the transport accepted; `null` when this one was counted
     *              already, or the subscriber is gone
     */
    public function countSoftBounce(string $subscriberId, ?string $notice): ?int;

    public function saveMembership(Membership $membership): void;

    /**
     * Keeps that a subscription is refused, unless the subscriber confirmed it or left meanwhile.
     */
    public function saveRefused(Membership $membership): void;

    /**
     * Marks the confirmation of a membership as sent, without touching its status: a subscriber may confirm meanwhile.
     */
    public function markConfirmationSent(string $subscriberId, string $listId, DateTimeImmutable $sentAt): void;

    public function membership(string $subscriberId, string $listId): ?Membership;

    /**
     * @return list<Membership>
     */
    public function memberships(string $subscriberId): array;

    /**
     * The ids of the subscribers of a list who may receive now — active on the list, and active or at the end of a
     * pause —, after an id, in order, so that a large list is read in pages.
     *
     * @return list<string>
     */
    public function recipients(string $listId, DateTimeImmutable $now, ?string $after, int $limit): array;

    /**
     * @return list<Membership> pending or refused, asked for and sent their confirmation before a moment, the oldest first
     */
    public function unconfirmed(DateTimeImmutable $before, int $limit): array;

    /**
     * Removes a membership that `unconfirmed()` gave.
     *
     * @return bool `false` when the person confirmed, left or asked again meanwhile, and it stays
     */
    public function removeUnconfirmed(Membership $membership, DateTimeImmutable $before): bool;

    /**
     * @return list<Membership> those left before a moment, the oldest first
     */
    public function ended(DateTimeImmutable $before, int $limit): array;

    /**
     * Removes a membership that `ended()` gave.
     *
     * @return bool `false` when the person subscribed again meanwhile, and it stays
     */
    public function removeEnded(Membership $membership, DateTimeImmutable $before): bool;

    /**
     * Keeps when the person last did something themselves, which answers the message that asked them to stay. Nothing
     * else of the subscriber changes, and `save()` leaves both moments as they are.
     */
    public function recordAction(string $id, DateTimeImmutable $at): void;

    /**
     * The subscribers who may receive now, have an active list and did nothing since a moment: neither an action, nor,
     * when none was kept yet, a subscription. Those already asked to stay are left out.
     *
     * @param DateTimeImmutable $queuedBefore leaves out, too, whoever has a message to stay queued since that moment
     *
     * @return list<string> their ids, in order
     */
    public function inactive(DateTimeImmutable $before, DateTimeImmutable $now, DateTimeImmutable $queuedBefore, int $limit): array;

    /**
     * Keeps that the message which asks to stay left.
     */
    public function markAskedToStay(string $id, DateTimeImmutable $at): void;

    /**
     * @return list<string> the ids of the subscribers asked to stay before a moment who did nothing since, the oldest first
     */
    public function unanswered(DateTimeImmutable $before, int $limit): array;

    /**
     * Takes a subscriber that `unanswered()` gave, to end their subscriptions.
     *
     * @return bool `false` when they answered meanwhile, or another process took them
     */
    public function claimUnanswered(string $id, DateTimeImmutable $before): bool;
}
