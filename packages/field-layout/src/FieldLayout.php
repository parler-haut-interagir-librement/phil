<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FormLogic\Contract\Expression;
use Phil\FormLogic\Exception\InvalidLogic;
use Phil\FormLogic\Logic\FieldCondition;
use Phil\FormLogic\Logic\FormLogic;
use Phil\FormLogic\Typing\Schema;
use Phil\FormLogic\Typing\TypeChecker;

/**
 * The declared layout of an edit form: its tabs, in order, and the context variables its conditions may read beside
 * the placed fields.
 *
 * A condition reads only the handles placed before its own placement, in reading order, and the context variables:
 * one pass in that order decides every placement, on the server as in the browser.
 */
final readonly class FieldLayout
{
    public const int MAX_TABS = 50;

    public const int MAX_PLACEMENTS = FormLogic::MAX_STEPS;

    public const int MAX_CONTEXT = 50;

    /** @var list<Tab> */
    public array $tabs;

    /** @var list<string> */
    public array $context;

    /** @var array<string, Placement> */
    private array $byHandle;

    /**
     * @param list<Tab>    $tabs
     * @param list<string> $context
     */
    public function __construct(array $tabs, array $context = [])
    {
        if ([] === $tabs || \count($tabs) > self::MAX_TABS) {
            throw InvalidLayout::because(\sprintf('A layout has 1 to %d tabs.', self::MAX_TABS));
        }

        if (\count($context) > self::MAX_CONTEXT) {
            throw InvalidLayout::because(\sprintf('A layout reads at most %d context variables.', self::MAX_CONTEXT));
        }

        $known = [];

        foreach ($context as $name) {
            if (isset($known[Names::check($name, 'context variable')])) {
                throw InvalidLayout::because(\sprintf('The context variable "%s" is declared twice.', $name));
            }

            $known[$name] = true;
        }

        $tabNames = [];
        $byHandle = [];

        foreach ($tabs as $tab) {
            if (isset($tabNames[$tab->name])) {
                throw InvalidLayout::because(\sprintf('The tab "%s" is declared twice.', $tab->name));
            }

            $tabNames[$tab->name] = true;

            foreach ($tab->placements as $placement) {
                $handle = $placement->handle;

                if (isset($known[$handle])) {
                    throw InvalidLayout::because(\sprintf('"%s" is placed twice, or is also a context variable: a field placed twice takes a handle of its own.', $handle), $handle);
                }

                foreach ($placement->reads() as $read) {
                    if (!isset($known[$read])) {
                        throw InvalidLayout::because(\sprintf('A condition of "%s" reads "%s", which is neither placed before it nor a context variable.', $handle, $read), $handle);
                    }
                }

                $known[$handle] = true;
                $byHandle[$handle] = $placement;
            }
        }

        if (\count($byHandle) > self::MAX_PLACEMENTS) {
            throw InvalidLayout::because(\sprintf('A layout places at most %d fields.', self::MAX_PLACEMENTS));
        }

        $this->tabs = $tabs;
        $this->context = $context;
        $this->byHandle = $byHandle;
    }

    /**
     * Every placement, in reading order, by handle.
     *
     * @return array<string, Placement>
     */
    public function placements(): array
    {
        return $this->byHandle;
    }

    public function placement(string $handle): ?Placement
    {
        return $this->byHandle[$handle] ?? null;
    }

    /**
     * The visibility conditions as the logic of phil/form-logic, in reading order: what its Stimulus controller replays
     * in the browser.
     */
    public function visibility(): FormLogic
    {
        $steps = [];

        foreach ($this->byHandle as $handle => $placement) {
            if ($placement->visibleWhen instanceof Expression) {
                $steps[] = new FieldCondition($handle, $placement->visibleWhen);
            }
        }

        return new FormLogic($steps);
    }

    /**
     * The editability conditions, by handle, as JsonLogic: what the browser replays to lock a field.
     *
     * @return array<string, mixed>
     */
    public function editability(): array
    {
        $rules = [];

        foreach ($this->byHandle as $handle => $placement) {
            if ($placement->editableWhen instanceof Expression) {
                $rules[$handle] = $placement->editableWhen->jsonLogic();
            }
        }

        return $rules;
    }

    /**
     * The layout as ArrayLayoutReader reads it, the imported field sets in place under their prefixes.
     *
     * @return array{context?: list<string>, tabs: list<array{name: string, label: string, fields: list<array<string, mixed>>}>}
     */
    public function toArray(): array
    {
        $tabs = array_map(static fn (Tab $tab): array => [
            'name' => $tab->name,
            'label' => $tab->label,
            'fields' => array_map(static fn (Placement $placement): array => $placement->toArray(), $tab->placements),
        ], $this->tabs);

        return [] === $this->context ? ['tabs' => $tabs] : ['context' => $this->context, 'tabs' => $tabs];
    }

    /**
     * Checks every condition against the types of the fields and of the context variables, as phil/form-logic types
     * them: a condition comparing a choice with a value it never takes is refused here.
     */
    public function check(Schema $schema, TypeChecker $checker = new TypeChecker()): void
    {
        foreach ($this->byHandle as $handle => $placement) {
            foreach ([$placement->visibleWhen, $placement->editableWhen] as $condition) {
                try {
                    if ($condition instanceof Expression) {
                        $checker->check($condition, $schema);
                    }
                } catch (InvalidLogic $exception) {
                    throw InvalidLayout::because(\sprintf('A condition of "%s" does not fit the types: %s', $handle, $exception->getMessage()), $handle, $exception);
                }
            }
        }
    }
}
