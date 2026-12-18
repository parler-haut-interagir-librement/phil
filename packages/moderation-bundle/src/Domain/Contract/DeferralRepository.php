<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\ModerationBundle\Domain\ValueObject\Deferral;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;

/**
 * Where the deferrals are kept: one per target, the latest replacing the one before.
 */
interface DeferralRepository
{
    public function defer(Deferral $deferral): void;

    /**
     * @phpstan-impure
     */
    public function on(TargetReference $target): ?Deferral;

    /**
     * Ends the deferral of the target, when there is one.
     *
     * @return int how many were ended
     */
    public function lift(TargetReference $target): int;

    /**
     * The deferrals still pending at the moment, of the types given or of every type, the soonest to resume first.
     *
     * @param positive-int $limit
     * @param list<string> $types
     *
     * @return list<Deferral>
     *
     * @phpstan-impure
     */
    public function pending(DateTimeImmutable $now, int $limit, array $types = []): array;

    /**
     * The deferrals the member made as a moderator, the latest first.
     *
     * @return list<Deferral>
     *
     * @phpstan-impure
     */
    public function madeBy(MemberId $moderator): array;

    /**
     * Removes the member from the deferrals they made, which stay with the role.
     *
     * @return int how many were changed
     */
    public function forget(MemberId $moderator): int;
}
