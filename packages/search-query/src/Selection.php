<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

use Phil\SearchQuery\Value\FilterValue;

/**
 * What a query asks of one field, all its filters together. A document answers when it has every value of `all`, at
 * least one of each list of `any`, and no value of `none`.
 */
final readonly class Selection
{
    /**
     * @param list<FilterValue>       $all  `tag:dice tag:solo`
     * @param list<list<FilterValue>> $any  `tag:dice,solo`
     * @param list<FilterValue>       $none `-tag:dice`
     */
    public function __construct(
        public array $all = [],
        public array $any = [],
        public array $none = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->all && [] === $this->any && [] === $this->none;
    }
}
