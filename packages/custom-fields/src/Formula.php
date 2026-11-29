<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidFormula;
use Phil\CustomFields\Internal\Evaluator;
use Phil\CustomFields\Internal\Node\NodeInterface;
use Phil\CustomFields\Internal\Parser;

/**
 * A parsed formula: arithmetic, comparisons, `and`, `or`, `not`, a few functions and aggregates of related records,
 * over numbers and booleans. A formula runs no code and reads nothing but the values handed to it; parsing and
 * computing are bounded by its size.
 *
 * A formula is parsed once, when its field is built, and computed as many times as there are records.
 */
final readonly class Formula
{
    public const int MAX_BYTES = 1_024;

    public const int MAX_NODES = 256;

    public const int MAX_DEPTH = 32;

    /**
     * @param list<string>                                  $fields     the fields of the same record the formula reads
     * @param list<array{relation: string, field: ?string}> $aggregates the relations it aggregates, with the field read
     *                                                                  (`null` for `count`)
     */
    private function __construct(
        public string $source,
        private NodeInterface $root,
        public array $fields,
        public array $aggregates,
    ) {
    }

    /**
     * @throws InvalidFormula when the source does not parse
     */
    public static function parse(string $source): self
    {
        [$root, $fields, $aggregates] = Parser::parse($source);

        return new self($source, $root, $fields, $aggregates);
    }

    /**
     * Computes the formula. A field missing from `$values` reads as `null`; a relation missing from `$related` has no
     * records.
     *
     * @param array<string, int|float|bool|null>                      $values  the values of the record, by key
     * @param array<string, list<array<string, int|float|bool|null>>> $related the values of the related records, by
     *                                                                         relation
     */
    public function evaluate(array $values = [], array $related = []): int|float|bool|null
    {
        return Evaluator::evaluate($this->root, $values, $related);
    }
}
