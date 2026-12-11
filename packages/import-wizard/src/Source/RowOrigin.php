<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Source;

/**
 * Where a row of a combined source comes from: the file among those stacked, the physical line in it, and the group a
 * pivot made it for. A combined source numbers its rows anew, so that each keeps a line of its own; this is the line to
 * open in the file to correct it.
 */
final readonly class RowOrigin
{
    public function __construct(
        public int $line,
        public ?string $file = null,
        public ?string $group = null,
    ) {
    }

    /**
     * `stock-levis.csv:4 [Lévis]`, `4 [Lévis]` or `stock-levis.csv:4`: the file and line, then the group.
     */
    public function describe(): string
    {
        $text = (null === $this->file ? '' : $this->file.':').$this->line;

        return null === $this->group ? $text : $text.' ['.$this->group.']';
    }
}
