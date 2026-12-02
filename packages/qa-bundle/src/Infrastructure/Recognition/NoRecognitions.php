<?php

declare(strict_types=1);

namespace Phil\QaBundle\Infrastructure\Recognition;

use Override;
use Phil\QaBundle\Application\Contract\RecognitionsInterface;
use Phil\QaBundle\Domain\Enum\RecognitionReason;

/**
 * Recognitions go nowhere: the votes and the accepted answer are only counted on the posts.
 */
final readonly class NoRecognitions implements RecognitionsInterface
{
    #[Override]
    public function grant(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
    }

    #[Override]
    public function withdraw(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
    }
}
