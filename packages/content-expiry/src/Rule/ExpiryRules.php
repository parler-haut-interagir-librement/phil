<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Rule;

use Phil\ContentExpiry\Exception\InvalidExpiry;

/**
 * The rule of each kind; a kind without one ages, is reviewed and expires only as its contents say.
 */
final readonly class ExpiryRules
{
    /** @var array<string, ExpiryRule> */
    private array $rules;

    /**
     * @throws InvalidExpiry when a kind has two rules
     */
    public function __construct(ExpiryRule ...$rules)
    {
        $byKind = [];

        foreach ($rules as $rule) {
            if (isset($byKind[$rule->kind])) {
                throw InvalidExpiry::because(\sprintf('The kind "%s" has two rules.', $rule->kind));
            }

            $byKind[$rule->kind] = $rule;
        }

        $this->rules = $byKind;
    }

    public function for(string $kind): ExpiryRule
    {
        return $this->rules[$kind] ?? new ExpiryRule($kind);
    }

    /**
     * @return list<string>
     */
    public function kinds(): array
    {
        return array_keys($this->rules);
    }
}
