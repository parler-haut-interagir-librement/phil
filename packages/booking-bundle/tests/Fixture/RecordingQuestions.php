<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Closure;
use Override;
use Phil\BookingBundle\Application\Contract\AppointmentQuestions;

/**
 * The answers kept in memory.
 */
final class RecordingQuestions implements AppointmentQuestions
{
    /** @var array<string, array{string, array<array-key, mixed>, string, ?string}> the form, the answers, the locale and the holder, by entry */
    public array $entries = [];

    /** @var ?Closure(): mixed what happens once the answers are kept */
    public ?Closure $afterwards = null;

    #[Override]
    public function answer(string $form, array $answers, string $locale, ?string $holder): string
    {
        $entry = 'entry-'.(\count($this->entries) + 1);
        $this->entries[$entry] = [$form, $answers, $locale, $holder];

        if ($this->afterwards instanceof Closure) {
            ($this->afterwards)();
        }

        return $entry;
    }

    #[Override]
    public function withdraw(string $entry): void
    {
        unset($this->entries[$entry]);
    }
}
