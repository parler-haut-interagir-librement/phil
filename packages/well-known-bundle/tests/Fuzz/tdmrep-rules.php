<?php

declare(strict_types=1);

/*
 * The rules of tdmrep.json on values nobody wrote, one rule a line: "1" or "0" for the reservation, a space, the
 * location, and after another space the policy. The rules are refused with `InvalidValue`, and nothing else, or written
 * as a JSON array of exactly their rules, in their order, each location a path pattern of ASCII whose only `$` ends it,
 * each policy an https:// URL given to a reservation only.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;
use Phil\WellKnownBundle\Domain\ValueObject\TdmRep;
use Phil\WellKnownBundle\Domain\ValueObject\TdmRepRule;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $given = [];

    try {
        $rules = [];

        foreach (explode("\n", $input) as $line) {
            $parts = explode(' ', $line, 3);
            $given[] = $parts;
            $rules[] = new TdmRepRule($parts[1] ?? '', '1' === $parts[0], $parts[2] ?? null);
        }

        $file = new TdmRep($rules);
    } catch (InvalidValue) {
        return;
    }

    $read = json_decode(json_encode($file->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), true, 4, \JSON_THROW_ON_ERROR);

    if (!is_array($read) || !array_is_list($read) || count($read) !== count($given)) {
        throw new LogicException('A tdmrep.json does not hold one rule for each rule given.');
    }

    $locations = [];

    foreach ($read as $index => $rule) {
        [$reservation, $location] = $given[$index];
        $policy = $given[$index][2] ?? null;
        $expected = ['location' => $location, 'tdm-reservation' => '1' === $reservation ? 1 : 0] + (null === $policy ? [] : ['tdm-policy' => $policy]);

        if ($expected !== $rule) {
            throw new LogicException('A rule of tdmrep.json is not the rule given.');
        }

        if (1 !== preg_match('{^/[!-#%-~]*\$?$}D', $location) || isset($locations[$location])) {
            throw new LogicException('A location is not a path of ASCII whose only "$" ends it, or comes twice.');
        }

        if (null !== $policy && (0 === $expected['tdm-reservation'] || 1 !== preg_match('{^https://[!-~]+$}Di', $policy))) {
            throw new LogicException('A policy is not an https:// URL, or is given to a rule that reserves nothing.');
        }

        $locations[$location] = true;
    }
});
$config->setMaxLen(1024);
