<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FieldLayout\Exception\InvalidLayout;

/**
 * A tab of an edit form: its name, its label and its placements, in order.
 */
final readonly class Tab
{
    /**
     * @param list<Placement> $placements
     */
    public function __construct(public string $name, public string $label, public array $placements)
    {
        Names::check($name, 'tab');
        Names::text($label, Placement::MAX_LABEL, 'label', $name);

        if ([] === $placements) {
            throw InvalidLayout::because(\sprintf('The tab "%s" places at least one field.', $name));
        }
    }

    /**
     * The placements in rows of four quarters: a placement starts a new row when it does not fit in what is left of
     * the current one.
     *
     * @return list<list<Placement>>
     */
    public function rows(): array
    {
        $rows = [];
        $row = [];
        $used = 0;

        foreach ($this->placements as $placement) {
            if ($used + $placement->width->value > Width::Full->value) {
                $rows[] = $row;
                $row = [];
                $used = 0;
            }

            $row[] = $placement;
            $used += $placement->width->value;
        }

        $rows[] = $row;

        return $rows;
    }
}
