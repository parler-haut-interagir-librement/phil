<?php

declare(strict_types=1);

namespace Phil\CustomFields\Internal;

use Phil\CustomFields\Internal\Node\AggregateNode;
use Phil\CustomFields\Internal\Node\BinaryNode;
use Phil\CustomFields\Internal\Node\CallNode;
use Phil\CustomFields\Internal\Node\ConstantNode;
use Phil\CustomFields\Internal\Node\FieldNode;
use Phil\CustomFields\Internal\Node\NodeInterface;
use Phil\CustomFields\Internal\Node\NumberNode;
use Phil\CustomFields\Internal\Node\UnaryNode;

/**
 * Computes a parsed formula. Nothing throws: a value of the wrong kind, a division by zero or a number too large to
 * be finite gives `null`, which the operators carry to the result.
 *
 * @internal
 */
final readonly class Evaluator
{
    /**
     * @param array<string, int|float|bool|null>                      $values
     * @param array<string, list<array<string, int|float|bool|null>>> $related
     */
    public static function evaluate(NodeInterface $node, array $values, array $related): int|float|bool|null
    {
        return match (true) {
            $node instanceof NumberNode => $node->value,
            $node instanceof ConstantNode => $node->value,
            $node instanceof FieldNode => $values[$node->name] ?? null,
            $node instanceof UnaryNode => self::unary($node->operator, self::evaluate($node->operand, $values, $related)),
            $node instanceof BinaryNode => self::binary($node, $values, $related),
            $node instanceof CallNode => self::call($node, $values, $related),
            $node instanceof AggregateNode => self::aggregate($node, $related[$node->relation] ?? []),
            default => null,
        };
    }

    private static function unary(string $operator, int|float|bool|null $value): int|float|bool|null
    {
        if ('not' === $operator) {
            return \is_bool($value) ? !$value : null;
        }

        return self::isNumber($value) ? self::finite(-$value) : null;
    }

    /**
     * @param array<string, int|float|bool|null>                      $values
     * @param array<string, list<array<string, int|float|bool|null>>> $related
     */
    private static function binary(BinaryNode $node, array $values, array $related): int|float|bool|null
    {
        $left = self::evaluate($node->left, $values, $related);
        $right = self::evaluate($node->right, $values, $related);

        return match ($node->operator) {
            'and' => false === $left || false === $right ? false : (true === $left && true === $right ? true : null),
            'or' => true === $left || true === $right ? true : (false === $left && false === $right ? false : null),
            '==', '!=', '<', '<=', '>', '>=' => self::compare($node->operator, $left, $right),
            default => self::isNumber($left) && self::isNumber($right) ? self::arithmetic($node->operator, $left, $right) : null,
        };
    }

    private static function compare(string $operator, int|float|bool|null $left, int|float|bool|null $right): ?bool
    {
        if (\is_bool($left) && \is_bool($right)) {
            return match ($operator) {
                '==' => $left === $right,
                '!=' => $left !== $right,
                default => null,
            };
        }

        if (!self::isNumber($left) || !self::isNumber($right)) {
            return null;
        }

        $order = $left <=> $right;

        return match ($operator) {
            '==' => 0 === $order,
            '!=' => 0 !== $order,
            '<' => $order < 0,
            '<=' => $order <= 0,
            '>' => $order > 0,
            default => $order >= 0,
        };
    }

    private static function arithmetic(string $operator, int|float $left, int|float $right): int|float|null
    {
        if (('/' === $operator || '%' === $operator) && 0 === ($right <=> 0)) {
            return null;
        }

        return self::finite(match ($operator) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $left / $right,
            default => \is_int($left) && \is_int($right) ? $left % $right : fmod($left, $right),
        });
    }

    /**
     * @param array<string, int|float|bool|null>                      $values
     * @param array<string, list<array<string, int|float|bool|null>>> $related
     */
    private static function call(CallNode $node, array $values, array $related): int|float|bool|null
    {
        if ('if' === $node->function) {
            $branch = true === self::evaluate($node->arguments[0], $values, $related) ? 1 : 2;

            return self::evaluate($node->arguments[$branch], $values, $related);
        }

        if ('coalesce' === $node->function) {
            $value = null;

            foreach ($node->arguments as $argument) {
                $value = self::evaluate($argument, $values, $related);

                if (null !== $value) {
                    break;
                }
            }

            return $value;
        }

        $arguments = array_map(static fn (NodeInterface $argument): int|float|bool|null => self::evaluate($argument, $values, $related), $node->arguments);

        return match ($node->function) {
            'min', 'max' => self::extreme($node->function, $arguments),
            'round' => self::round($arguments[0], $arguments[1] ?? 0),
            default => self::isNumber($arguments[0]) ? self::rounding($node->function, $arguments[0]) : null,
        };
    }

    /**
     * @param list<int|float|bool|null> $values
     */
    private static function extreme(string $function, array $values): int|float|null
    {
        $numbers = [];

        foreach ($values as $value) {
            if (\is_bool($value)) {
                return null;
            }

            if (null !== $value) {
                $numbers[] = $value;
            }
        }

        if ([] === $numbers) {
            return null;
        }

        return 'min' === $function ? min($numbers) : max($numbers);
    }

    private static function round(int|float|bool|null $value, int|float|bool|null $precision): int|float|null
    {
        if (!self::isNumber($value) || !\is_int($precision) || $precision < 0 || $precision > 10) {
            return null;
        }

        return \is_int($value) ? $value : round($value, $precision);
    }

    private static function rounding(string $function, int|float $value): int|float
    {
        if (\is_int($value) && 'abs' !== $function) {
            return $value;
        }

        // abs() of the smallest integer is the float it overflows into.
        return match ($function) {
            'abs' => abs($value),
            'floor' => floor($value),
            default => ceil($value),
        };
    }

    /**
     * @param list<array<string, int|float|bool|null>> $rows
     */
    private static function aggregate(AggregateNode $node, array $rows): int|float|null
    {
        if ('count' === $node->function) {
            return \count($rows);
        }

        $numbers = [];

        foreach ($rows as $row) {
            $value = $row[(string) $node->field] ?? null;

            if (self::isNumber($value)) {
                $numbers[] = $value;
            }
        }

        return match ($node->function) {
            'sum' => self::finite(array_sum($numbers)),
            'avg' => [] === $numbers ? null : self::finite(array_sum($numbers) / \count($numbers)),
            default => [] === $numbers ? null : self::extreme($node->function, $numbers),
        };
    }

    /**
     * @phpstan-assert-if-true int|float $value
     */
    private static function isNumber(int|float|bool|null $value): bool
    {
        return \is_int($value) || \is_float($value);
    }

    private static function finite(int|float $value): int|float|null
    {
        return \is_float($value) && !is_finite($value) ? null : $value;
    }
}
