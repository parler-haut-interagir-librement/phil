<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Fixture;

use Override;
use Phil\QaBundle\Application\Contract\RecognitionsInterface;
use Phil\QaBundle\Domain\Enum\RecognitionReason;

/**
 * Keeps each recognition granted or withdrawn as "+reason by>member subject" or "-reason by>member subject".
 */
final class RecordingRecognitions implements RecognitionsInterface
{
    /** @var list<string> */
    public array $log = [];

    public function clear(): void
    {
        $this->log = [];
    }

    #[Override]
    public function grant(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
        $this->log[] = \sprintf('+%s %s>%s %s', $reason->value, $by, $member, $subject);
    }

    #[Override]
    public function withdraw(RecognitionReason $reason, string $by, string $member, string $subject): void
    {
        $this->log[] = \sprintf('-%s %s>%s %s', $reason->value, $by, $member, $subject);
    }
}
