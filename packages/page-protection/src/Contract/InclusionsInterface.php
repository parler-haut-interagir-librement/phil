<?php

declare(strict_types=1);

namespace Phil\PageProtection\Contract;

/**
 * Which pages include which: the pages that transclude a template, a block or another page. A protection of editing
 * that cascades reaches the pages its page includes.
 */
interface InclusionsInterface
{
    /**
     * The pages that directly include at least one of these pages, each once, in any order.
     *
     * @param list<string> $subjects
     *
     * @return list<string>
     */
    public function includersOf(array $subjects): array;
}
