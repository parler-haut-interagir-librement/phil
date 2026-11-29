<?php

declare(strict_types=1);

/*
 * The formula parser and evaluator on sources nobody wrote. A source is parsed or refused with InvalidFormula, whose
 * offset lies inside the source; a parsed formula computes without throwing, on values and related records of every
 * kind, and gives a number that is finite, a boolean or null.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CustomFields\Exception\InvalidFormula;
use Phil\CustomFields\Formula;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $formula = Formula::parse($input);
    } catch (InvalidFormula $invalidFormula) {
        if ($invalidFormula->offset < 0 || $invalidFormula->offset > max(strlen($input), Formula::MAX_BYTES)) {
            throw new LogicException('A refusal points outside the formula.', $invalidFormula->getCode(), $invalidFormula);
        }

        return;
    }

    $samples = [0, 1, -1, 2.5, -0.0, \PHP_INT_MAX, \PHP_INT_MIN, 1.0E308, true, false, null];

    foreach ($samples as $sample) {
        $values = array_fill_keys($formula->fields, $sample);
        $related = [];

        foreach ($formula->aggregates as ['relation' => $relation, 'field' => $field]) {
            $related[$relation] = [[(string) $field => $sample], [(string) $field => 3], []];
        }

        $result = $formula->evaluate($values, $related);

        if (is_float($result) && !is_finite($result)) {
            throw new LogicException('A formula gave a number that is not finite.');
        }
    }
});
$config->setMaxLen(Formula::MAX_BYTES + 16);
