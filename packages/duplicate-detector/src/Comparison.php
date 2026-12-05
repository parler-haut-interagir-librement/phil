<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;

/**
 * Two records compared: the score in bits, the sum of the weights of their fields, the verdict, and each field's part,
 * so that the person who decides sees why.
 */
final readonly class Comparison
{
    /**
     * @param list<FieldScore> $fields one per rule, in the order of the rules
     */
    public function __construct(
        public string $left,
        public string $right,
        public array $fields,
        public float $score,
        public Verdict $verdict,
    ) {
    }

    /**
     * The fields that speak against the match, the strongest first: what holds a merge back.
     *
     * @return list<FieldScore>
     */
    public function contradictions(): array
    {
        $fields = array_filter($this->fields, static fn (FieldScore $field): bool => $field->contradicts());
        usort($fields, static fn (FieldScore $a, FieldScore $b): int => $a->weight <=> $b->weight);

        return $fields;
    }

    /**
     * The fields that speak for the match, the strongest first.
     *
     * @return list<FieldScore>
     */
    public function agreements(): array
    {
        $fields = array_filter($this->fields, static fn (FieldScore $field): bool => $field->supports());
        usort($fields, static fn (FieldScore $a, FieldScore $b): int => $b->weight <=> $a->weight);

        return $fields;
    }

    /**
     * The score as a probability that both records are the same thing, given the share of duplicates expected among
     * the pairs compared (the prior, above 0 and below 1).
     */
    public function probability(float $prior): float
    {
        if (!($prior > 0.0) || !($prior < 1.0)) {
            throw InvalidConfiguration::because(\sprintf('the share of duplicates expected is above 0 and below 1; got %s', InvalidConfiguration::number($prior)));
        }

        $odds = $prior / (1.0 - $prior) * 2.0 ** $this->score;

        return is_infinite($odds) ? 1.0 : $odds / (1.0 + $odds);
    }
}
