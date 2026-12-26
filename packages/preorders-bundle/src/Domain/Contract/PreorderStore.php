<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\Release;

/**
 * Where the releases and their pre-orders are kept.
 */
interface PreorderStore
{
    public function findRelease(string $key): ?Release;

    /**
     * Adds the release, or writes over the one of the same key.
     */
    public function saveRelease(Release $release): void;

    public function findPreorder(string $orderNumber): ?Preorder;

    /**
     * Adds the pre-order, or writes over the one of the same order.
     */
    public function savePreorder(Preorder $preorder): void;

    /**
     * The open pre-orders of the release, the earliest placed first, then by order number.
     *
     * @param positive-int $limit
     *
     * @return list<string> the order numbers, at most `$limit`
     */
    public function openPreorders(string $releaseKey, int $limit): array;

    /**
     * The open pre-orders of the release whose buyer did not stop the reminders and was last reminded, or else placed
     * it, at `$remindedBy` or before, in the order of `openPreorders()`.
     *
     * @param positive-int $limit
     *
     * @return list<string> the order numbers, at most `$limit`
     */
    public function remindablePreorders(string $releaseKey, DateTimeImmutable $remindedBy, int $limit): array;

    /**
     * The open pre-orders of the release whose buyer is not told yet that it is out, and whose notice was never asked
     * for, or last asked for at `$requestedBy` or before, in the order of `openPreorders()`.
     *
     * @param positive-int $limit
     *
     * @return list<string> the order numbers, at most `$limit`
     */
    public function unnoticedPreorders(string $releaseKey, DateTimeImmutable $requestedBy, int $limit): array;

    /**
     * The open pre-orders of the release whose buyer was told it is out at `$noticedBy` or before, in the order of
     * `openPreorders()`.
     *
     * @param positive-int $limit
     *
     * @return list<string> the order numbers, at most `$limit`
     */
    public function noticedPreorders(string $releaseKey, DateTimeImmutable $noticedBy, int $limit): array;

    /**
     * The cancelled pre-orders of the release whose cancellation the application is to be told at `$dueBy` or before,
     * the earliest due first, then by order number: one that keeps failing goes behind the others.
     *
     * @param positive-int $limit
     *
     * @return list<string> the order numbers, at most `$limit`
     */
    public function unconfirmedCancellations(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array;

    /**
     * The pre-orders of the release billed or lapsed, which the application is to be told at `$dueBy` or before, in the
     * order of `unconfirmedCancellations()`. One without a due time, closed by a version before 0.4 for instance, is
     * never among them: its buyer would be charged again.
     *
     * @param positive-int $limit
     *
     * @return list<string> the order numbers, at most `$limit`
     */
    public function unconfirmedBillings(string $releaseKey, DateTimeImmutable $dueBy, int $limit): array;
}
