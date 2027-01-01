<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Contract;

use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;

/**
 * Where the named rules are kept. Every change is checked against the revision it was made on: a change made on an
 * older revision, or a rule added under a name another request took first, is refused with `StaleRule`.
 */
interface NamedRuleRepositoryInterface
{
    /** The most rules one page returns. */
    public const int MAX_PAGE = 1000;

    public function get(string $name): ?NamedRule;

    /**
     * Stores the rule at the revision it holds.
     *
     * @throws StaleRule when another request stored a rule under the same name first
     */
    public function add(NamedRule $rule): void;

    /**
     * Stores the changes of a rule read from this repository, and raises its revision.
     *
     * @throws StaleRule when the stored revision is no longer the one the rule was read at
     */
    public function save(NamedRule $rule): void;

    /**
     * @throws StaleRule when the stored revision is no longer the one the rule was read at
     */
    public function remove(NamedRule $rule): void;

    /**
     * The rules in order of name, after the name given, in one scope or in all.
     *
     * @param int $limit how many, from 1 to `MAX_PAGE`: a smaller number reads one, a larger one `MAX_PAGE`
     *
     * @return list<NamedRule>
     */
    public function page(?string $scope = null, ?string $after = null, int $limit = 100): array;
}
