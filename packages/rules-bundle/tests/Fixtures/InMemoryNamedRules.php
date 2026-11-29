<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Fixtures;

use Closure;
use Override;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;

/**
 * The named rules in memory, raising the revision on each save as the version column does, and counting its reads.
 */
final class InMemoryNamedRules implements NamedRuleRepositoryInterface
{
    public int $reads = 0;

    /** @var array<string, NamedRule> */
    private array $rules = [];

    #[Override]
    public function get(string $name): ?NamedRule
    {
        ++$this->reads;

        return $this->rules[$name] ?? null;
    }

    #[Override]
    public function add(NamedRule $rule): void
    {
        if (isset($this->rules[$rule->name])) {
            throw StaleRule::concurrent($rule->name);
        }

        $this->rules[$rule->name] = $rule;
    }

    #[Override]
    public function save(NamedRule $rule): void
    {
        self::bump($rule);
        $this->rules[$rule->name] = $rule;
    }

    #[Override]
    public function remove(NamedRule $rule): void
    {
        unset($this->rules[$rule->name]);
    }

    #[Override]
    public function page(?string $scope = null, ?string $after = null, int $limit = 100): array
    {
        $rules = array_filter(
            $this->rules,
            static fn (NamedRule $rule): bool => (null === $scope || $rule->scope === $scope) && (null === $after || strcmp($rule->name, $after) > 0),
        );
        ksort($rules, \SORT_STRING);

        return \array_slice(array_values($rules), 0, $limit);
    }

    /**
     * Stores a rule as it is, without checking it: a rule a scope may since have stopped accepting.
     */
    public function put(NamedRule $rule): void
    {
        $this->rules[$rule->name] = $rule;
    }

    private static function bump(NamedRule $rule): void
    {
        Closure::bind(static function (NamedRule $rule): void {
            ++$rule->revision;
        }, null, NamedRule::class)($rule);
    }
}
