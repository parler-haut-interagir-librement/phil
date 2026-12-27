<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

/**
 * What a writer said more simply than the document, gathered while it writes.
 *
 * @internal
 */
final class Simplifications
{
    /**
     * @var array<string, true>
     */
    private array $names = [];

    public function add(string $name): void
    {
        $this->names[$name] = true;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->names);
        sort($names, \SORT_STRING);

        return $names;
    }
}
