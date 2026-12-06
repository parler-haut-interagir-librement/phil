<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Messenger;

use Phil\TrustLevelsBundle\Application\Evaluations;
use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;

/**
 * Evaluates the member the message names.
 */
final readonly class EvaluateMemberHandler
{
    public function __construct(
        private Evaluations $evaluations,
    ) {
    }

    public function __invoke(EvaluateMember $message): void
    {
        $this->evaluations->evaluate($message->member);
    }
}
