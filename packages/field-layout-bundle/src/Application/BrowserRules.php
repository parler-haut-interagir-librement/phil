<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Application;

use Phil\FieldLayout\FieldLayout;
use Phil\FormLogic\Contract\Expression;

/**
 * The conditions of a layout as the browser replays them, in the steps of the logic controller of phil/form-logic: for
 * each placement in reading order, its editability as a computed variable named `@editable:` and its handle, which the
 * lock controller of this bundle reads, then its visibility as a field condition. Both are evaluated on the same data as
 * on the server: the handles placed before, a hidden one read as null.
 *
 * The browser reads only the controls of the form: a context variable is no control, so each `{"var": name}` that reads
 * one becomes its value, and each name of `missing` or `missing_some` that is a context variable with a value is taken
 * out, `missing_some` then needing as many fewer. The rules then give in the browser what they give on the server.
 */
final readonly class BrowserRules
{
    /** The prefix of the computed variable that tells whether a placement is editable. */
    public const string EDITABLE = '@editable:';

    /**
     * @param array<string, mixed> $context the values of the context variables, by name
     *
     * @return list<array{field: string, when: mixed}|array{compute: string, type: string, value: mixed}>
     */
    public function steps(FieldLayout $layout, array $context): array
    {
        $steps = [];

        foreach ($layout->placements() as $handle => $placement) {
            if ($placement->editableWhen instanceof Expression) {
                $steps[] = ['compute' => self::EDITABLE.$handle, 'type' => 'boolean', 'value' => ['!!' => [$this->bind($placement->editableWhen->jsonLogic(), $context)]]];
            }

            if ($placement->visibleWhen instanceof Expression) {
                $steps[] = ['field' => $handle, 'when' => $this->bind($placement->visibleWhen->jsonLogic(), $context)];
            }
        }

        return $steps;
    }

    /**
     * The rule with the context variables it reads written in as values.
     *
     * @param array<string, mixed> $context
     */
    public function bind(mixed $rule, array $context): mixed
    {
        if (!\is_array($rule)) {
            return $rule;
        }

        if (1 !== \count($rule) || array_is_list($rule)) {
            return array_map(fn (mixed $item): mixed => $this->bind($item, $context), $rule);
        }

        $operator = (string) array_key_first($rule);
        $arguments = $rule[$operator];

        return match ($operator) {
            'var' => $this->variable($arguments, $context),
            'missing' => ['missing' => match (true) {
                !\is_array($arguments) => $this->absent([$arguments], $context),
                array_is_list($arguments) => $this->absent($arguments, $context),
                default => $this->bind($arguments, $context),
            }],
            'missing_some' => ['missing_some' => $this->someAbsent($arguments, $context)],
            default => [$operator => $this->bind($arguments, $context)],
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    private function variable(mixed $arguments, array $context): mixed
    {
        $list = \is_array($arguments) ? array_values($arguments) : [$arguments];
        $name = $list[0] ?? null;

        if (!\is_string($name) || !\array_key_exists(explode('.', $name)[0], $context)) {
            return ['var' => $this->bind($arguments, $context)];
        }

        $value = $this->path($name, $context);

        if (null === $value && \array_key_exists(1, $list)) {
            return $this->bind($list[1], $context);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function path(string $name, array $context): mixed
    {
        $value = $context;

        foreach (explode('.', $name) as $segment) {
            if (!\is_array($value) || !\array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * The names that can still be missing in the browser: the context variables that have a value are taken out.
     *
     * @param array<array-key, mixed> $names
     * @param array<string, mixed>    $context
     *
     * @return list<mixed>
     */
    private function absent(array $names, array $context): array
    {
        $left = [];

        foreach ($names as $name) {
            if (!$this->present($name, $context)) {
                $left[] = $this->bind($name, $context);
            }
        }

        return $left;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function someAbsent(mixed $arguments, array $context): mixed
    {
        if (!\is_array($arguments) || !\is_int($arguments[0] ?? null) || !\is_array($arguments[1] ?? null) || 2 !== \count($arguments)) {
            return $this->bind($arguments, $context);
        }

        $names = $arguments[1];
        $left = $this->absent($names, $context);

        return [max(0, $arguments[0] - (\count($names) - \count($left))), $left];
    }

    /**
     * @param array<string, mixed> $context
     */
    private function present(mixed $name, array $context): bool
    {
        if (!\is_string($name) || !\array_key_exists(explode('.', $name)[0], $context)) {
            return false;
        }

        $value = $this->path($name, $context);

        return null !== $value && '' !== $value;
    }
}
