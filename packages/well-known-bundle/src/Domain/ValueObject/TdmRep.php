<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Domain\ValueObject;

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;

/**
 * `/.well-known/tdmrep.json` (W3C TDMRep): the rules of the site, in their order. An agent applies the first rule whose
 * location matches a path, so the most specific come first; a path no rule matches is left unset, neither reserved
 * nor free.
 */
final readonly class TdmRep
{
    public const int MAX_RULES = 1000;

    /**
     * @param list<TdmRepRule> $rules
     *
     * @throws InvalidValue when there are no rules, more than 1 000, or two of one location, the second of which no
     *                      agent would ever apply
     */
    public function __construct(
        public array $rules,
    ) {
        if ([] === $rules || \count($rules) > self::MAX_RULES) {
            throw InvalidValue::because(\sprintf('A tdmrep.json holds from 1 to %d rules.', self::MAX_RULES));
        }

        $rulesByLocation = array_count_values(array_map(static fn (TdmRepRule $rule): string => $rule->location, $rules));
        $repeated = array_find_key($rulesByLocation, static fn (int $count): bool => $count > 1);

        if (null !== $repeated) {
            throw InvalidValue::because(\sprintf('The location "%s" has two rules in tdmrep.json: agents apply the first only.', $repeated));
        }
    }

    /**
     * @return list<array{location: string, tdm-reservation: 0|1, tdm-policy?: string}>
     */
    public function toArray(): array
    {
        return array_map(static fn (TdmRepRule $rule): array => $rule->toArray(), $this->rules);
    }
}
