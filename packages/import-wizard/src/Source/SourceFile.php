<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Source;

use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\InvalidProfile;
use Phil\ImportWizard\Profile\HeaderName;

/**
 * One file of a `StackedRowSource`: the name its rows are traced back to, its rows, and the cells every row of it
 * receives, by header — the warehouse a stock file is about, when the file does not say it.
 */
final readonly class SourceFile
{
    /**
     * @param array<array-key, string> $constants the cell each row receives, by header — a header of digits is an integer key
     */
    public function __construct(
        public string $name,
        public RowSource $source,
        public array $constants = [],
    ) {
        if ('' === trim($name)) {
            throw InvalidProfile::because('A file of a stacked source needs a name.');
        }

        foreach (array_keys($constants) as $header) {
            if ('' === HeaderName::fold((string) $header)) {
                throw InvalidProfile::because(\sprintf('A cell given to every row of "%s" needs a header with a letter or a digit.', $name));
            }
        }
    }
}
