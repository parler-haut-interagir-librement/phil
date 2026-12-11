<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

/**
 * The total a file declares against the sum of the rows the import writes: `24 computed of 26 declared, a difference
 * of 2`. A sum checks the file whole: each quantity may be valid while one is wrong.
 */
final readonly class TotalCheck
{
    /**
     * @param int|null $declared the whole number of the total row, null when the file has none or it is not a number
     * @param int|null $line     the line of the total row, null when the file has none
     */
    public function __construct(
        public string $column,
        public int $computed,
        public ?int $declared = null,
        public ?int $line = null,
    ) {
    }

    /**
     * What the file declares beyond the sum, negative when it declares less; null when it declares nothing.
     */
    public function difference(): ?int
    {
        return null === $this->declared ? null : $this->declared - $this->computed;
    }

    public function matches(): bool
    {
        return 0 === $this->difference();
    }
}
