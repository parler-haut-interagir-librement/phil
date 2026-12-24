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
     * Forgets a subscriber, their memberships and the soft bounces counted.
     */
    public function remove(string $id): void;

    /**
     * Counts a soft bounce, once for a notice however often it is received, even by two processes at once. The count is
     * the store's: a subscriber read before is not saved after.
     *
     * @param ?string $notice what the bounce is about, the same when it is received again; `null` when nothing says it
     *
     * @return ?int the soft bounces of the subscriber since the last message delivered; `null` when this one was counted
     *              already, or the subscriber is gone
     */
    public function countSoftBounce(string $subscriberId, ?string $notice): ?int;

    public function saveMembership(Membership $membership): void;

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
}
