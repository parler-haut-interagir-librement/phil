<?php

declare(strict_types=1);

/*
 * The check the fuzz targets of the readers with tables share, under a tight budget of table cells: a source read holds
 * no more cells in its tables than the budget, and a source refused for its cells is read without a budget, since a
 * reader of a written format never throws but for its budgets.
 *
 * Required by the targets, which give it the reading of an input under a budget.
 */

use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Reader\Reading;

/**
 * @param Closure(int): Reading $read the reading of the input under a budget of table cells
 */
return static function (Closure $read): void {
    $budget = 256;

    try {
        $reading = $read($budget);
    } catch (InputTooComplex $inputTooComplex) {
        if ('cells' !== $inputTooComplex->budget) {
            throw $inputTooComplex;
        }

        $read(\PHP_INT_MAX);

        return;
    }

    $cells = 0;
    $count = static function (mixed $node) use (&$count, &$cells): void {
        if (!is_array($node)) {
            return;
        }

        if ('table' === ($node['type'] ?? null) && is_array($node['data']['content'] ?? null)) {
            foreach ($node['data']['content'] as $row) {
                $cells += is_array($row) ? count($row) : 0;
            }
        }

        foreach ($node as $child) {
            $count($child);
        }
    };
    $count(json_decode(json_encode($reading->document, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));

    if ($cells > $budget) {
        throw new LogicException(sprintf('The tables of a source read under a budget of %d cells hold %d.', $budget, $cells));
    }
};
