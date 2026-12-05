<?php

declare(strict_types=1);

/*
 * The similarities, a comparison and a merge plan on any two values, read from the input split at its first NUL byte.
 * A value that is not UTF-8 is refused by Record; otherwise each similarity stays between 0 and 1, gives the same
 * either way round and 1 for a value with itself, the score of a comparison is the sum of its weights and its verdict
 * follows the thresholds, and a merge plan keeps both records and takes each value from one of them.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Exception\InvalidRecord;
use Phil\DuplicateDetector\Level;
use Phil\DuplicateDetector\Merge\MergePlanner;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\DigitsOnly;
use Phil\DuplicateDetector\Normalizer\StripAccents;
use Phil\DuplicateDetector\Record;
use Phil\DuplicateDetector\Rule;
use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;
use Phil\DuplicateDetector\Similarity\Levenshtein;
use Phil\DuplicateDetector\Similarity\TokenSet;
use Phil\DuplicateDetector\Similarity\Trigram;
use Phil\DuplicateDetector\Thresholds;
use Phil\DuplicateDetector\Verdict;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$similarities = ['exact' => new Exact(), 'levenshtein' => new Levenshtein(), 'jaro' => new JaroWinkler(), 'trigram' => new Trigram(), 'tokens' => new TokenSet()];
$normalizers = [new Casefold(), new StripAccents()];
$rules = [];

foreach ($similarities as $field => $similarity) {
    $rules[] = new Rule($field, $similarity, [new Level(0.9, 0.9, 0.05), new Level(0.6, 0.06, 0.15), new Level(0.0, 0.04, 0.8)], $normalizers);
}

$rules[] = Rule::agreement('digits', new Exact(), 0.95, 0.01, normalizers: [new DigitsOnly()]);
$thresholds = new Thresholds(8.0, 2.0);
$detector = new DuplicateDetector($rules, $thresholds);
$planner = new MergePlanner();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($similarities, $detector, $thresholds, $planner): void {
    $parts = explode("\x00", $input, 2);
    $leftValue = $parts[0];
    $rightValue = $parts[1] ?? $parts[0].'x';

    try {
        $fields = static fn (string $value): array => ['exact' => $value, 'levenshtein' => $value, 'jaro' => $value, 'trigram' => $value, 'tokens' => $value, 'digits' => $value];
        $left = new Record('left', $fields($leftValue));
        $right = new Record('right', $fields($rightValue));
    } catch (InvalidRecord) {
        // A value that is not UTF-8.
        return;
    }

    foreach ($similarities as $name => $similarity) {
        foreach ([[$leftValue, $rightValue], [$leftValue, $leftValue]] as [$a, $b]) {
            if ('' === $a || '' === $b) {
                continue;
            }

            $forth = $similarity->compare($a, $b);
            $back = $similarity->compare($b, $a);

            if (!($forth >= 0.0) || !($forth <= 1.0)) {
                throw new LogicException(sprintf('The similarity %s is out of 0 to 1: %s.', $name, var_export($forth, true)));
            }

            if (abs($forth - $back) > 1e-12) {
                throw new LogicException(sprintf('The similarity %s depends on the order of its values.', $name));
            }

            if ($a === $b && 1.0 !== $forth) {
                throw new LogicException(sprintf('The similarity %s of a value with itself is not 1.', $name));
            }
        }
    }

    $comparison = $detector->compare($left, $right);
    $sum = 0.0;

    foreach ($comparison->fields as $field) {
        $sum += $field->weight;
    }

    if (!is_finite($comparison->score) || abs($sum - $comparison->score) > 1e-9) {
        throw new LogicException('The score is not the sum of the weights.');
    }

    if ($thresholds->verdict($comparison->score) !== $comparison->verdict || ($comparison->score >= 8.0) !== (Verdict::Duplicate === $comparison->verdict)) {
        throw new LogicException('The verdict does not follow the thresholds.');
    }

    $plan = $planner->plan($left, [$right]);

    if ([$left, $right] !== $plan->originals) {
        throw new LogicException('A merge plan lost an original record.');
    }

    foreach ($plan->record()->fields as $field => $value) {
        if (null !== $value && $value !== $leftValue && $value !== $rightValue) {
            throw new LogicException(sprintf('The merged field %s holds a value neither record had.', $field));
        }
    }
});
$config->setMaxLen(512);
