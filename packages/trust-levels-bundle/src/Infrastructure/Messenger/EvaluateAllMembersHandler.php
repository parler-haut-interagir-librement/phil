<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Messenger;

use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sends one {@see EvaluateMember} per member the activity source lists, so that the workers share the run and a
 * failure retries one member, not the run; without a bus, evaluates them here, one after the other.
 */
final readonly class EvaluateAllMembersHandler
{
    public function __construct(
        private Evaluations $evaluations,
        private ?MessageBusInterface $bus = null,
        private int $batch = 500,
    ) {
    }

    public function __invoke(): void
    {
        if (!$this->bus instanceof MessageBusInterface) {
            $this->evaluations->evaluateAll($this->batch);

            return;
        }
        foreach ($this->evaluations->members($this->batch) as $member) {
            $this->bus->dispatch(new EvaluateMember($member));
        }
    }
}
