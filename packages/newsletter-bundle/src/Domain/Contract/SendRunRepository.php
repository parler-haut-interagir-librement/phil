<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Model\SendRun;

/**
 * Where the send runs are kept. Their counts are added to, never written over, and their state changes only from the
 * state it was read in, so that workers sending the messages of one run at the same moment lose nothing.
 */
interface SendRunRepository
{
    /**
     * Keeps a new send run unless one of the same id is there.
     *
     * @param string|null $layout the source of the layout its messages take, empty for the house layout; `null` when its
     *                            campaign names no template
     *
     * @return bool `false` when it was already there
     */
    public function create(SendRun $run, ?string $layout = null): bool;

    public function get(string $id): ?SendRun;

    /**
     * The source of the layout the run keeps, apart from the run since it may be long; `null` when it keeps none.
     */
    public function layout(string $id): ?string;

    /**
     * The running send runs whose messages are not all queued yet, started since a moment and last asked for before
     * another, of campaigns still being sent.
     *
     * @return list<SendRun>
     */
    public function stalled(DateTimeImmutable $startedSince, DateTimeImmutable $askedBefore): array;

    /**
     * Marks a send run as asked for again, if it was not since `$askedBefore`.
     *
     * @return bool `false` when another worker asked for it first
     */
    public function askAgain(string $id, DateTimeImmutable $askedBefore, DateTimeImmutable $now): bool;

    /**
     * How many send runs the bundle paused itself and nobody resumed nor cancelled.
     */
    public function countPausedAutomatically(): int;

    /**
     * The send runs of a campaign, by number.
     *
     * @return list<SendRun>
     */
    public function ofCampaign(string $campaignId): array;

    /**
     * The sum of a count over the send runs started since a moment under a sender profile: the one the run
     * keeps, else, for a run that keeps none, the campaign's, else its list's.
     */
    public function totalOfProfile(string $senderProfile, SendRunCounter $counter, DateTimeImmutable $since): int;

    /**
     * Adds to a count of the run.
     */
    public function add(string $runId, SendRunCounter $counter, int $by = 1): void;

    /**
     * Keeps how many messages the run queued, once they are all queued.
     */
    public function queuedAll(SendRun $run): void;

    /**
     * Keeps the state of the run, its pause and its end, if the stored run is still in the state `$from`.
     *
     * @return bool `false` when another worker changed the state first
     */
    public function transition(SendRun $run, SendRunStatus $from): bool;
}
