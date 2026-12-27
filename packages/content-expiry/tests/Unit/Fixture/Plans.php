<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Exception\ActionRefused;

/**
 * What is planned, by content, language and transition; it refuses when asked to.
 */
final class Plans implements ExpirySchedule
{
    /** @var array<string, string> */
    public array $planned = [];

    public bool $refuses = false;

    #[Override]
    public function plan(Publication $publication, string $transition, DateTimeImmutable $at): void
    {
        if ($this->refuses) {
            throw ActionRefused::because('It is in a batch.');
        }

        $this->planned[$this->key($publication).$transition] = $at->format('Y-m-d H:i:s e');
    }

    #[Override]
    public function isPlanned(Publication $publication, string $transition): bool
    {
        return isset($this->planned[$this->key($publication).$transition]);
    }

    #[Override]
    public function cancel(Publication $publication, ?string $transition = null): void
    {
        foreach (array_keys($this->planned) as $key) {
            if (null === $transition ? str_starts_with($key, $this->key($publication)) : $key === $this->key($publication).$transition) {
                unset($this->planned[$key]);
            }
        }
    }

    private function key(Publication $publication): string
    {
        return $publication->reference->toString().'@'.$publication->locale->value.' ';
    }
}
