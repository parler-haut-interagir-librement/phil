<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Contract;

use DateTimeImmutable;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Transfer;

/**
 * Where the transfers are kept, pending and ended alike. The library checks every identifier and every bound before it
 * calls the store. "Pending" below means the status, whatever the expiry; "waiting", pending and not expired yet.
 */
interface OwnershipTransferStoreInterface
{
    public function find(string $transfer): ?Transfer;

    /**
     * Records a transfer; one with the same identifier is replaced.
     */
    public function save(Transfer $transfer): void;

    /**
     * The pending transfer of the resource, if there is one: there is one at most.
     */
    public function pendingFor(ResourceRef $resource): ?Transfer;

    /**
     * The pending transfers offered to the member, the oldest offer first.
     *
     * @return list<Transfer>
     */
    public function pendingTo(string $member, int $limit): array;

    /**
     * The pending transfers the member offered, the oldest offer first.
     *
     * @return list<Transfer>
     */
    public function pendingFrom(string $member, int $limit): array;

    /**
     * The transfers offered to the member that are pending and expire after that time, the oldest offer first. The
     * limit counts those only: expired offers nobody ended yet never take the place of one that waits.
     *
     * @return list<Transfer>
     */
    public function waitingTo(string $member, DateTimeImmutable $now, int $limit): array;

    /**
     * The transfers the member offered that are pending and expire after that time, the oldest offer first, limited as
     * `waitingTo()` is.
     *
     * @return list<Transfer>
     */
    public function waitingFrom(string $member, DateTimeImmutable $now, int $limit): array;

    /**
     * The pending transfers whose expiry is at or before that time, the earliest expiry first.
     *
     * @return list<Transfer>
     */
    public function pendingExpiredAt(DateTimeImmutable $now, int $limit): array;

    /**
     * Every transfer of the resource, in the order they were offered.
     *
     * @return list<Transfer>
     */
    public function historyOf(ResourceRef $resource, int $limit, int $offset): array;

    /**
     * Every transfer the member gave, received or settled, in the order they were offered.
     *
     * @return list<Transfer>
     */
    public function involving(string $member): array;

    /**
     * Removes every transfer of the resource.
     */
    public function forgetResource(ResourceRef $resource): void;

    /**
     * Takes the member's name off every transfer, as Transfer::withoutMember() does; the transfers stay.
     */
    public function forgetMember(string $member): void;
}
