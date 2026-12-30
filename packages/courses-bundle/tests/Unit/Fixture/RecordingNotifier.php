<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Fixture;

use Override;
use Phil\CoursesBundle\Application\Contract\TrainingNotifier;
use Phil\CoursesBundle\Domain\Model\Obligation;
use Phil\CoursesBundle\Domain\Training\TrainingNotice;
use RuntimeException;

/**
 * Keeps the notices of the mandatory training, each as `<notice> <recipient> <course> <cycle>`; those named in
 * `failing`, as `<notice> <recipient>`, are refused.
 */
final class RecordingNotifier implements TrainingNotifier
{
    /** @var list<string> */
    public private(set) array $sent = [];

    /** @var list<string> */
    public array $failing = [];

    #[Override]
    public function notify(TrainingNotice $notice, string $recipient, Obligation $obligation): void
    {
        if (\in_array($notice->value.' '.$recipient, $this->failing, true)) {
            throw new RuntimeException('No '.$notice->value.' for '.$recipient.'.');
        }

        $this->sent[] = \sprintf('%s %s %s %d', $notice->value, $recipient, $obligation->course->value, $obligation->cycle);
    }

    /**
     * @return list<string> the notices sent since the last call
     */
    public function take(): array
    {
        $sent = $this->sent;
        $this->sent = [];

        return $sent;
    }
}
