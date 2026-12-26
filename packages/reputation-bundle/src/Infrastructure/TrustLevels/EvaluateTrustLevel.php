<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\TrustLevels;

use Phil\Reputation\Event\ReputationChanged;
use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Evaluates the trust level of a member whose reputation changed, by message when the application has a bus. A failure is
 * logged, not thrown: the recognition is already recorded, and the scheduled evaluation comes back to the member.
 */
final readonly class EvaluateTrustLevel
{
    public function __construct(
        private ?Evaluations $evaluations,
        private ?MessageBusInterface $bus = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(ReputationChanged $event): void
    {
        if (!$this->evaluations instanceof Evaluations) {
            return;
        }

        $member = $event->change->member;

        try {
            if ($this->bus instanceof MessageBusInterface) {
                $this->bus->dispatch(new EvaluateMember($member));
            } else {
                $this->evaluations->evaluate($member);
            }
        } catch (Throwable $throwable) {
            $this->logger?->error('The trust level of a member was not evaluated after a change of their reputation.', ['exception' => $throwable]);
        }
    }
}
