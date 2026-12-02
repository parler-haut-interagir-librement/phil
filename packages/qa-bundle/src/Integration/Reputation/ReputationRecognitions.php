<?php

declare(strict_types=1);

namespace Phil\QaBundle\Integration\Reputation;

use Override;
use Phil\QaBundle\Application\Contract\RecognitionsInterface;
use Phil\QaBundle\Domain\Enum\RecognitionReason;
use Phil\Reputation\Reputation;

/**
 * The recognitions of the questions and answers as the reputation of phil/reputation: each reason a kind of its rules,
 * `helpful` for a vote and `accepted` for an accepted answer by default.
 */
final readonly class ReputationRecognitions implements RecognitionsInterface
{
    public const array DEFAULT_KINDS = [
        'question_upvoted' => 'helpful',
        'answer_upvoted' => 'helpful',
        'answer_accepted' => 'accepted',
    ];

    /**
     * @param array<string, string> $kinds the kind of recognition of each reason, by the value of the reason; a reason
     *                                     left out gives no reputation
     */
    public function __construct(
        private Reputation $reputation,
        private array $kinds = self::DEFAULT_KINDS,
    ) {
    }

    #[Override]
    public function grant(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
        $kind = $this->kinds[$reason->value] ?? null;

        if (null !== $kind) {
            $this->reputation->recognize($kind, $by, $member, $subject);
        }
    }

    #[Override]
    public function withdraw(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
        $kind = $this->kinds[$reason->value] ?? null;

        if (null !== $kind) {
            $this->reputation->retract($kind, $by, $member, $subject);
        }
    }
}
