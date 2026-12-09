<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * What a paste, a shopping list or a past order would do to the cart, line by line, before anything is written.
 */
final readonly class QuickOrderPreview
{
    /**
     * @param list<QuickOrderLine> $lines in the order they were asked for
     */
    public function __construct(
        public PasteMode $mode,
        public array $lines,
    ) {
    }

    /**
     * @return list<QuickOrderLine>
     */
    public function resolved(): array
    {
        return array_values(array_filter($this->lines, static fn (QuickOrderLine $line): bool => LineStatus::Resolved === $line->status));
    }

    /**
     * @return list<QuickOrderLine> the lines that would not apply, each with its status
     */
    public function problems(): array
    {
        return array_values(array_filter($this->lines, static fn (QuickOrderLine $line): bool => LineStatus::Resolved !== $line->status));
    }
}
