<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Model\Delivery;

/**
 * Where the deliveries are kept.
 */
interface DeliveryRepository
{
    /**
     * Keeps a new delivery unless one of the same id is there.
     *
     * @return bool `false` when it was already there
     */
    public function create(Delivery $delivery): bool;

    /**
     * Keeps what became of a delivery `create()` kept. One forgotten meanwhile is not brought back, and one whose bounce
     * came meanwhile stays bounced.
     */
    public function save(Delivery $delivery): void;

    /**
     * Marks a delivery still to send — queued or failed — as being sent, and says whether it did: of two workers
     * handed the same message, only the one whose claim lands sends it. Saving the delivery ends the claim.
     */
    public function claim(string $id, DateTimeImmutable $now): bool;

    /**
     * Closes as interrupted the deliveries claimed before a moment and never saved since, the oldest first.
     *
     * @param DateTimeImmutable $createdBefore the same for a delivery whose claim has no moment, claimed before version
     *                                         0.11: the moment before which it was created
     *
     * @return list<Delivery> the deliveries closed, each given to one caller only
     */
    public function interrupt(DateTimeImmutable $claimedBefore, DateTimeImmutable $createdBefore, int $limit): array;

    /**
     * Puts the interrupted deliveries of a send run back among those still to send.
     *
     * @return int how many
     */
    public function requeueInterrupted(string $runId): int;

    public function get(string $id): ?Delivery;

    /**
     * @return list<Delivery>
     */
    public function ofSubscriber(string $subscriberId): array;

    /**
     * How many deliveries of a campaign are in each state.
     *
     * @return array<value-of<DeliveryStatus>, int>
     */
    public function countByStatus(string $campaignId): array;

    /**
     * How many deliveries the send run queued.
     */
    public function countOfRun(string $runId): int;

    /**
     * The ids of the deliveries of a send run still to send, queued or failed, in pages by id.
     *
     * @param string|null $after the last id of the page before
     *
     * @return list<string>
     */
    public function pendingOfRun(string $runId, ?string $after, int $limit): array;

    /**
     * Skips the deliveries of a send run still to send.
     *
     * @return int how many were skipped
     */
    public function skipPendingOfRun(string $runId): int;

    /**
     * Forgets the deliveries of a subscriber.
     *
     * @return int how many were forgotten
     */
    public function removeOfSubscriber(string $subscriberId): int;

    /**
     * Deletes the deliveries created before a moment, the oldest first; those of a send run still queuing stay, or its
     * resumption would create them again and send twice.
     *
     * @return int how many were deleted
     */
    public function purge(DateTimeImmutable $before, int $limit): int;
}
