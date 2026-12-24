<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\NotificationsBundle\Application\Contract\DigestRuns;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;

final class Runs implements DigestRuns
{
    /** @var array<string, DateTimeImmutable> */
    public array $covered = [];

    #[Override]
    public function coveredUntil(DigestFrequency $frequency): ?DateTimeImmutable
    {
        return $this->covered[$frequency->value] ?? null;
    }

    #[Override]
    public function record(DigestFrequency $frequency, DateTimeImmutable $coveredUntil): void
    {
        $this->covered[$frequency->value] = $coveredUntil;
    }
}
