<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\PageProtection\Contract\InclusionsInterface;

/**
 * Which pages include which, in memory, for tests and scripts.
 */
final readonly class InMemoryInclusions implements InclusionsInterface
{
    /**
     * @param array<string, list<string>> $includers the pages that include each page, by the included page
     */
    public function __construct(private array $includers = [])
    {
    }

    /**
     * The same inclusions, with `$page` included by `$includers`.
     */
    public function with(string $page, string ...$includers): self
    {
        $all = $this->includers;
        $all[$page] = [...$all[$page] ?? [], ...array_values($includers)];

        return new self($all);
    }

    public function includersOf(array $subjects): array
    {
        $found = [];

        foreach ($subjects as $subject) {
            foreach ($this->includers[$subject] ?? [] as $includer) {
                $found[$includer] = $includer;
            }
        }

        return array_values($found);
    }
}
