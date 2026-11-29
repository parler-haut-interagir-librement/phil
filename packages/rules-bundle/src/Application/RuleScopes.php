<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application;

use Phil\Rules\Exception\RulesException;
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Json\RuleWriter;
use Phil\Rules\Limits;
use Phil\Rules\Rule;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\Exception\UnknownScope;
use Phil\RulesBundle\Domain\Model\NamedRule;

/**
 * The scopes the configuration declares, each with the registry of the condition types its rules may name: the
 * generic comparisons of phil/rules when enabled, and the types tagged for the scope or for every scope. A rule is read
 * against its scope, so a price rule cannot name a condition of access, and every rule is held to the same limits.
 *
 * Immutable and without state: one instance serves every request of a worker.
 */
final readonly class RuleScopes
{
    /** @var array<string, ConditionTypes> */
    private array $scopes;

    /**
     * @param array<string, ConditionTypes> $scopes the registry of each scope, by name
     */
    public function __construct(array $scopes, public Limits $limits = new Limits())
    {
        foreach (array_map(strval(...), array_keys($scopes)) as $scope) {
            NamedRule::assertScope($scope);
        }

        ksort($scopes, \SORT_STRING);
        $this->scopes = $scopes;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->scopes));
    }

    public function has(string $scope): bool
    {
        return isset($this->scopes[$scope]);
    }

    /**
     * @throws UnknownScope when the scope is not declared
     */
    public function types(string $scope): ConditionTypes
    {
        return $this->scopes[$scope] ?? throw UnknownScope::named($scope, $this->names());
    }

    /**
     * The reader of the rules of a scope, bounded by the limits.
     *
     * @throws UnknownScope when the scope is not declared
     */
    public function reader(string $scope): RuleReader
    {
        return new RuleReader($this->types($scope), $this->limits);
    }

    /**
     * Reads a rule in its JSON form, or already decoded, against the types of its scope.
     *
     * @param string|array<array-key, mixed> $definition
     *
     * @throws UnknownScope   when the scope is not declared
     * @throws RulesException when the rule is refused or passes a bound
     */
    public function read(string $scope, string|array $definition): Rule
    {
        $reader = $this->reader($scope);

        return \is_string($definition) ? $reader->fromJson($definition) : $reader->fromArray($definition);
    }

    /**
     * Every type of a scope with the schema of its operands, for a rule builder or an API description.
     *
     * @return array<string, list<array{name: string, kind: string, required: bool, choices?: list<string>, maxLength?: int, maxItems?: int, min?: int, max?: int}>>
     *
     * @throws UnknownScope when the scope is not declared
     */
    public function describe(string $scope): array
    {
        return $this->types($scope)->describe();
    }

    /**
     * The canonical JSON form of a rule and its fingerprint, the SHA-256 of that text, as `RuleWriter` writes them.
     *
     * @return array{0: string, 1: string}
     */
    public static function canonical(Rule $rule): array
    {
        $json = new RuleWriter()->toJson($rule);

        return [$json, hash('sha256', $json)];
    }
}
