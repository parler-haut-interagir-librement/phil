<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Override;
use Phil\ShareLinks\Contract\DailySalts;

/**
 * Salts kept in memory, one random salt per day; only the day asked last is kept, as a store deletes the past ones.
 */
final class InMemoryDailySalts implements DailySalts
{
    private ?string $day = null;

    private string $salt = '';

    #[Override]
    public function saltFor(string $day): string
    {
        if ($day !== $this->day) {
            $this->day = $day;
            $this->salt = random_bytes(32);
        }

        return $this->salt;
    }
}
