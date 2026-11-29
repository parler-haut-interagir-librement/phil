<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application;

use InvalidArgumentException;
use Phil\Rules\Evaluation\Result;
use Phil\Rules\Exception\RulesException;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Rule;
use Phil\RulesBundle\Application\Exception\BrokenRule;
use Phil\RulesBundle\Application\Exception\RuleScopeMismatch;
use Phil\RulesBundle\Application\Exception\UnknownRule;
use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Domain\Event\RuleDefined;
use Phil\RulesBundle\Domain\Event\RuleRemoved;
use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The named rules of the application: defined, revised and removed against the revision the caller read, checked
 * against their scope before they are stored, and evaluated by name.
 *
 * A rule is read from the store and compiled once per request, then kept for the rest of it; the oldest compiled rule is
 * forgotten past the capacity, and all of them between two requests of a worker (`kernel.reset`), so that a revision
 * stored by another process is read on the next request. A stored rule its scope no longer accepts is never evaluated:
 * it throws `BrokenRule`.
 */
final class RuleBook implements ResetInterface
{
    /** @var array<string, array{scope: string, rule: Rule}> */
    private array $compiled = [];

    /**
     * @param int $capacity how many compiled rules one request keeps, from 1 to 100,000
     */
    public function __construct(
        private readonly NamedRuleRepositoryInterface $rules,
        private readonly RuleScopes $scopes,
        private readonly ClockInterface $clock,
        private readonly ?EventDispatcherInterface $events = null,
        private readonly int $capacity = 256,
    ) {
        if ($capacity < 1 || $capacity > 100000) {
            throw new InvalidArgumentException(\sprintf('The capacity of the compiled rules is between 1 and 100000, not %d.', $capacity));
        }
    }

    /**
     * The rule stored under this name, compiled against its scope.
     *
     * @throws UnknownRule when no rule is stored under the name
     * @throws BrokenRule  when its scope no longer accepts the stored rule
     */
    public function rule(string $name): Rule
    {
        return $this->compiled($name)['rule'];
    }

    /**
     * The scope of the rule stored under this name: what its facts are about.
     *
     * @throws UnknownRule when no rule is stored under the name
     * @throws BrokenRule  when its scope no longer accepts the stored rule
     */
    public function scopeOf(string $name): string
    {
        return $this->compiled($name)['scope'];
    }

    /**
     * Whether the named rule holds for these facts, with the trace that explains it.
     *
     * @throws UnknownRule    when no rule is stored under the name
     * @throws BrokenRule     when its scope no longer accepts the stored rule
     * @throws RulesException when the evaluation passes the limit of evaluations
     */
    public function evaluate(string $name, FactSource $facts): Result
    {
        return $this->rule($name)->evaluate($facts);
    }

    /**
     * @throws UnknownRule    when no rule is stored under the name
     * @throws BrokenRule     when its scope no longer accepts the stored rule
     * @throws RulesException when the evaluation passes the limit of evaluations
     */
    public function passes(string $name, FactSource $facts): bool
    {
        return $this->evaluate($name, $facts)->passed;
    }

    /**
     * The stored rule, as the store keeps it, or null.
     */
    public function find(string $name): ?NamedRule
    {
        return $this->rules->get($name);
    }

    /**
     * Stores a rule under a name, or stores a new definition or label of the rule already there.
     *
     * The definition is read against the scope and stored in its canonical form. `$expectedRevision` is the revision the
     * caller read: 0 for a name not defined yet. Storing what is already stored changes nothing and announces nothing.
     *
     * @param string|array<array-key, mixed> $definition the rule in its JSON form, or already decoded
     *
     * @throws InvalidNamedRule  when the name or the label breaks its form
     * @throws UnknownScope      when the scope is not declared
     * @throws RulesException    when the scope refuses the rule or the rule passes a bound
     * @throws RuleScopeMismatch when the name belongs to another scope
     * @throws StaleRule         when the stored revision is not the expected one
     */
    public function define(string $name, string $scope, string|array $definition, ?string $label = null, int $expectedRevision = 0): NamedRule
    {
        NamedRule::assertName($name);
        [$json, $fingerprint] = RuleScopes::canonical($this->scopes->read($scope, $definition));
        $now = $this->clock->now();
        $stored = $this->rules->get($name);

        if (!$stored instanceof NamedRule) {
            if (0 !== $expectedRevision) {
                throw StaleRule::expected($name, $expectedRevision, 0);
            }

            $stored = NamedRule::define($name, $scope, $label, $json, $fingerprint, $now);
            $this->rules->add($stored);
        } else {
            if ($stored->scope !== $scope) {
                throw RuleScopeMismatch::of($name, $stored->scope, $scope);
            }

            if ($stored->revision() !== $expectedRevision) {
                throw StaleRule::expected($name, $expectedRevision, $stored->revision());
            }

            if (!$stored->revise($label, $json, $fingerprint, $now)) {
                return $stored;
            }

            $this->rules->save($stored);
        }

        unset($this->compiled[$name]);
        $this->events?->dispatch(new RuleDefined($name, $scope, $stored->revision(), $fingerprint));

        return $stored;
    }

    /**
     * Removes the rule stored under a name, at the revision the caller read.
     *
     * @throws UnknownRule when no rule is stored under the name
     * @throws StaleRule   when the stored revision is not the expected one
     */
    public function remove(string $name, int $expectedRevision): void
    {
        $stored = $this->rules->get($name) ?? throw UnknownRule::named($name);

        if ($stored->revision() !== $expectedRevision) {
            throw StaleRule::expected($name, $expectedRevision, $stored->revision());
        }

        $this->rules->remove($stored);
        unset($this->compiled[$name]);
        $this->events?->dispatch(new RuleRemoved($name, $stored->scope, $expectedRevision));
    }

    /**
     * Forgets the compiled rules, as between two requests.
     */
    public function reset(): void
    {
        $this->compiled = [];
    }

    /**
     * @return array{scope: string, rule: Rule}
     */
    private function compiled(string $name): array
    {
        if (isset($this->compiled[$name])) {
            return $this->compiled[$name];
        }

        $stored = $this->rules->get($name) ?? throw UnknownRule::named($name);

        try {
            $rule = $this->scopes->read($stored->scope, $stored->definition());
        } catch (RulesException|UnknownScope $exception) {
            throw BrokenRule::of($name, $exception);
        }

        if (\count($this->compiled) >= $this->capacity) {
            // The array keeps the order of compilation: its first key is the oldest compiled.
            unset($this->compiled[(string) array_key_first($this->compiled)]);
        }

        return $this->compiled[$name] = ['scope' => $stored->scope, 'rule' => $rule];
    }
}
