<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Qa;

use Closure;
use Override;
use Phil\QaBundle\Application\Contract\RecognitionsInterface;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;
use Phil\ReputationBundle\Application\HeldEvents;
use Phil\ReputationBundle\Application\Standings;

/**
 * Runs the recognitions of phil/qa-bundle, which calls `Reputation` directly, under the lock of the member and in one
 * transaction, as `Recognitions` does; the events of the reputation leave once it is committed.
 *
 * Only the recognitions the package sends to the reputation are wrapped: a service of the application that calls
 * `Recognitions` takes the lock itself, and would wait for it forever inside this one.
 */
final readonly class SerializedRecognitions implements RecognitionsInterface
{
    public function __construct(
        private RecognitionsInterface $inner,
        private MemberLocksInterface $locks,
        private LedgerTransactionInterface $transaction,
        private Standings $standings,
        private HeldEvents $events,
    ) {
    }

    #[Override]
    public function grant(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
        $this->serialized($member, function () use ($reason, $by, $member, $subject): null {
            $this->inner->grant($reason, $by, $member, $subject);

            return null;
        });
    }

    #[Override]
    public function withdraw(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
        $this->serialized($member, function () use ($reason, $by, $member, $subject): null {
            $this->inner->withdraw($reason, $by, $member, $subject);

            return null;
        });
    }

    /**
     * @param Closure(): null $work
     */
    private function serialized(string $member, Closure $work): void
    {
        $this->events->during(function () use ($member, $work): void {
            $this->locks->synchronized($member, fn (): mixed => $this->transaction->run($work));
            $this->standings->forget($member);
        });
    }
}
