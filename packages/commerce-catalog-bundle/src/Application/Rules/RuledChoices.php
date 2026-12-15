<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application\Rules;

use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Rules\Evaluation\Result;
use Phil\Rules\Fact\FactSource;

/**
 * The payment or delivery methods a sale may choose: each method the configuration gives a condition is offered only
 * when it passes; a method without one is always offered.
 *
 * The conditions are read when the service is built: a misspelt one throws there, never offers or hides a method by
 * mistake.
 */
final readonly class RuledChoices
{
    /**
     * @param array<string, string> $conditions the stored condition of each method, by the method's code
     */
    public function __construct(
        private SaleConditions $reader,
        private array $conditions = [],
    ) {
        foreach ($this->conditions as $code => $json) {
            if ('' === $code) {
                throw InvalidValue::because('A ruled payment or delivery method has a code.');
            }

            $this->reader->read($json);
        }
    }

    /**
     * The methods among these that the sale may choose, in the order given.
     *
     * @param list<string> $codes
     *
     * @return list<string>
     */
    public function eligible(array $codes, FactSource $sale): array
    {
        return array_values(array_filter($codes, fn (string $code): bool => $this->allows($code, $sale)));
    }

    public function allows(string $code, FactSource $sale): bool
    {
        return $this->why($code, $sale)->passed ?? true;
    }

    /**
     * The evaluation of a method's condition, with the leaves that decided it; `null` for a method without one.
     */
    public function why(string $code, FactSource $sale): ?Result
    {
        $json = $this->conditions[$code] ?? null;

        return null === $json ? null : $this->reader->read($json)->evaluate($sale);
    }
}
