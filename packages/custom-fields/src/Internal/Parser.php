<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal;

use Phil\CustomFields\Exception\InvalidFormula;
use Phil\CustomFields\Formula;
use Phil\CustomFields\Internal\Node\AggregateNode;
use Phil\CustomFields\Internal\Node\BinaryNode;
use Phil\CustomFields\Internal\Node\CallNode;
use Phil\CustomFields\Internal\Node\ConstantNode;
use Phil\CustomFields\Internal\Node\FieldNode;
use Phil\CustomFields\Internal\Node\NodeInterface;
use Phil\CustomFields\Internal\Node\NumberNode;
use Phil\CustomFields\Internal\Node\UnaryNode;

/**
 * A recursive descent parser of the formula language, one instance per formula. Every limit is checked as it is
 * reached, so that a hostile formula costs at most `Formula::MAX_BYTES` bytes of reading.
 *
 * @internal
 */
final class Parser
{
    /** The functions of values and of related records, with their least and greatest numbers of arguments. */
    private const array FUNCTIONS = [
        'if' => [3, 3],
        'min' => [1, 16],
        'max' => [1, 16],
        'abs' => [1, 1],
        'round' => [1, 2],
        'floor' => [1, 1],
        'ceil' => [1, 1],
        'coalesce' => [1, 16],
        'sum' => [1, 1],
        'avg' => [1, 1],
        'count' => [1, 1],
    ];

    private const string TOKENS = '/\G(?:(?<space>\s+)|(?<number>\d+(?:\.\d+)?)|(?<name>[A-Za-z_][A-Za-z0-9_]*)|(?<symbol><=|>=|==|!=|[-+*\/%(),.<>]))/';

    /** @var list<array{string, string, int}> type ('number', 'name', 'symbol' or 'end'), text and byte offset */
    private array $tokens = [];

    private int $position = 0;

    private int $nodes = 0;

    private int $depth = 0;

    /** @var array<string, true> */
    private array $fields = [];

    /** @var array<string, array{relation: string, field: ?string}> */
    private array $aggregates = [];

    private function __construct(
        private readonly string $source,
    ) {
    }

    /**
     * @return array{NodeInterface, list<string>, list<array{relation: string, field: ?string}>} the root, the fields
     *                                                                                           read and the
     *                                                                                           aggregates
     *
     * @throws InvalidFormula
     */
    public static function parse(string $source): array
    {
        if (\strlen($source) > Formula::MAX_BYTES) {
            throw InvalidFormula::at(Formula::MAX_BYTES, \sprintf('A formula has at most %d bytes', Formula::MAX_BYTES));
        }

        $parser = new self($source);
        $parser->tokenize();

        if ('end' === $parser->tokens[0][0]) {
            throw InvalidFormula::at(0, 'The formula is empty');
        }

        $root = $parser->parseOr();
        $parser->expectEnd();

        return [$root, array_keys($parser->fields), array_values($parser->aggregates)];
    }

    private function tokenize(): void
    {
        $length = \strlen($this->source);
        $offset = 0;

        while ($offset < $length) {
            if (1 !== preg_match(self::TOKENS, $this->source, $match, \PREG_UNMATCHED_AS_NULL, $offset)) {
                throw InvalidFormula::at($offset, 'Unexpected character');
            }

            $text = $match[0];

            if (null !== $match['number']) {
                if (\strlen($text) > 32) {
                    throw InvalidFormula::at($offset, 'A number has at most 32 characters');
                }

                $this->tokens[] = ['number', $text, $offset];
            } elseif (null !== $match['name']) {
                if (\strlen($text) > 64) {
                    throw InvalidFormula::at($offset, 'A name has at most 64 characters');
                }

                $this->tokens[] = ['name', $text, $offset];
            } elseif (null !== $match['symbol']) {
                $this->tokens[] = ['symbol', $text, $offset];
            }

            $offset += \strlen($text);
        }

        $this->tokens[] = ['end', '', $length];
    }

    private function parseOr(): NodeInterface
    {
        $left = $this->parseAnd();

        while ($this->isName('or')) {
            ++$this->position;
            $left = $this->node(new BinaryNode('or', $left, $this->parseAnd()));
        }

        return $left;
    }

    private function parseAnd(): NodeInterface
    {
        $left = $this->parseNot();

        while ($this->isName('and')) {
            ++$this->position;
            $left = $this->node(new BinaryNode('and', $left, $this->parseNot()));
        }

        return $left;
    }

    private function parseNot(): NodeInterface
    {
        if (!$this->isName('not')) {
            return $this->parseComparison();
        }

        ++$this->position;
        $this->enter();
        $operand = $this->parseNot();
        --$this->depth;

        return $this->node(new UnaryNode('not', $operand));
    }

    private function parseComparison(): NodeInterface
    {
        $left = $this->parseAdditive();
        $operator = $this->symbol();

        if (\in_array($operator, ['<', '<=', '>', '>=', '==', '!='], true)) {
            ++$this->position;
            $left = $this->node(new BinaryNode($operator, $left, $this->parseAdditive()));
        }

        return $left;
    }

    private function parseAdditive(): NodeInterface
    {
        $left = $this->parseMultiplicative();

        while (\in_array($operator = $this->symbol(), ['+', '-'], true)) {
            ++$this->position;
            $left = $this->node(new BinaryNode($operator, $left, $this->parseMultiplicative()));
        }

        return $left;
    }

    private function parseMultiplicative(): NodeInterface
    {
        $left = $this->parseUnary();

        while (\in_array($operator = $this->symbol(), ['*', '/', '%'], true)) {
            ++$this->position;
            $left = $this->node(new BinaryNode($operator, $left, $this->parseUnary()));
        }

        return $left;
    }

    private function parseUnary(): NodeInterface
    {
        if ('-' !== $this->symbol()) {
            return $this->parsePrimary();
        }

        ++$this->position;
        $this->enter();
        $operand = $this->parseUnary();
        --$this->depth;

        return $this->node(new UnaryNode('-', $operand));
    }

    private function parsePrimary(): NodeInterface
    {
        [$type, $text, $offset] = $this->tokens[$this->position];

        if ('number' === $type) {
            ++$this->position;

            return $this->node(new NumberNode(str_contains($text, '.') || \strlen($text) > 18 ? (float) $text : (int) $text));
        }

        if ('(' === $text && 'symbol' === $type) {
            ++$this->position;
            $this->enter();
            $inner = $this->parseOr();
            --$this->depth;
            $this->expect(')');

            return $inner;
        }

        if ('name' !== $type) {
            throw InvalidFormula::at($offset, 'end' === $type ? 'The formula ends where a value is expected' : 'A value is expected');
        }

        ++$this->position;

        return match ($text) {
            'true' => $this->node(new ConstantNode(true)),
            'false' => $this->node(new ConstantNode(false)),
            'null' => $this->node(new ConstantNode(null)),
            'and', 'or', 'not' => throw InvalidFormula::at($offset, \sprintf('"%s" needs a value before it', $text)),
            default => $this->parseName($text, $offset),
        };
    }

    private function parseName(string $name, int $offset): NodeInterface
    {
        $next = $this->symbol();

        if ('(' === $next) {
            return $this->parseCall($name, $offset);
        }

        if ('.' === $next) {
            throw InvalidFormula::at($offset, 'A field of related records is read only through sum, avg, min or max');
        }

        $this->fields[$name] = true;

        return $this->node(new FieldNode($name));
    }

    private function parseCall(string $function, int $offset): NodeInterface
    {
        if (!\array_key_exists($function, self::FUNCTIONS)) {
            throw InvalidFormula::at($offset, \sprintf('Unknown function "%s"', $function));
        }

        ++$this->position;
        $this->enter();

        $aggregate = match ($function) {
            'sum', 'avg' => $this->parseRelationField($function, true),
            'min', 'max' => $this->parseRelationField($function, false),
            'count' => $this->parseRelation(),
            default => null,
        };

        if ($aggregate instanceof AggregateNode) {
            --$this->depth;
            $this->expect(')');
            $this->aggregates[$aggregate->relation.'.'.$aggregate->field] = ['relation' => $aggregate->relation, 'field' => $aggregate->field];

            return $this->node($aggregate);
        }

        $arguments = [];

        if (')' !== $this->symbol()) {
            $arguments[] = $this->parseOr();

            while (',' === $this->symbol()) {
                ++$this->position;
                $arguments[] = $this->parseOr();
            }
        }

        --$this->depth;
        $this->expect(')');
        [$least, $most] = self::FUNCTIONS[$function];
        $count = \count($arguments);

        if ($count < $least || $count > $most) {
            throw InvalidFormula::at($offset, $least === $most ? \sprintf('%s() takes %d argument(s), %d given', $function, $least, $count) : \sprintf('%s() takes from %d to %d arguments, %d given', $function, $least, $most, $count));
        }

        return $this->node(new CallNode($function, $arguments));
    }

    /**
     * `relation.field` as the only argument of an aggregate; for `min` and `max`, which also take plain values,
     * nothing is consumed unless the argument is exactly that.
     */
    private function parseRelationField(string $function, bool $required): ?AggregateNode
    {
        $relation = $this->tokens[$this->position];
        $dot = $this->tokens[$this->position + 1] ?? null;
        $field = $this->tokens[$this->position + 2] ?? null;
        $close = $this->tokens[$this->position + 3] ?? null;

        if ('name' === $relation[0]
            && null !== $dot && ['symbol', '.'] === [$dot[0], $dot[1]]
            && null !== $field && 'name' === $field[0]
            && null !== $close && ['symbol', ')'] === [$close[0], $close[1]]) {
            $this->position += 3;

            return new AggregateNode($function, $relation[1], $field[1]);
        }

        if ($required) {
            throw InvalidFormula::at($relation[2], \sprintf('%s() takes one field of related records, as relation.field', $function));
        }

        return null;
    }

    private function parseRelation(): AggregateNode
    {
        $relation = $this->tokens[$this->position];
        $close = $this->tokens[$this->position + 1] ?? null;

        if ('name' !== $relation[0] || null === $close || ['symbol', ')'] !== [$close[0], $close[1]]) {
            throw InvalidFormula::at($relation[2], 'count() takes the name of one relation');
        }

        ++$this->position;

        return new AggregateNode('count', $relation[1], null);
    }

    private function node(NodeInterface $node): NodeInterface
    {
        if (++$this->nodes > Formula::MAX_NODES) {
            throw InvalidFormula::at($this->tokens[$this->position][2], \sprintf('A formula has at most %d nodes', Formula::MAX_NODES));
        }

        return $node;
    }

    private function enter(): void
    {
        if (++$this->depth > Formula::MAX_DEPTH) {
            throw InvalidFormula::at($this->tokens[$this->position][2], \sprintf('A formula nests at most %d levels', Formula::MAX_DEPTH));
        }
    }

    private function isName(string $name): bool
    {
        [$type, $text] = $this->tokens[$this->position];

        return 'name' === $type && $name === $text;
    }

    private function symbol(): ?string
    {
        [$type, $text] = $this->tokens[$this->position];

        return 'symbol' === $type ? $text : null;
    }

    private function expect(string $symbol): void
    {
        if ($symbol !== $this->symbol()) {
            throw InvalidFormula::at($this->tokens[$this->position][2], \sprintf('"%s" is expected', $symbol));
        }

        ++$this->position;
    }

    private function expectEnd(): void
    {
        [$type, $text, $offset] = $this->tokens[$this->position];

        if ('end' !== $type) {
            throw InvalidFormula::at($offset, \sprintf('Unexpected "%s"', $text));
        }
    }
}
