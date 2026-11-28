<?php

declare(strict_types=1);

/*
 * The codec on values nobody wrote: whatever it reads, it gives a draw or a set of rules, or refuses with
 * InvalidEncoding, never throws anything else nor warns. A draw it gives is encoded and decoded again, then mended
 * after a withdrawal and a late arrival; rules it gives draw their own participants. Both may only refuse with
 * NoValidDraw.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Drawer;
use Phil\SecretSanta\Exception\InvalidEncoding;
use Phil\SecretSanta\Exception\NoValidDraw;
use Phil\SecretSanta\JsonCodec;
use Phil\SecretSanta\Repairer;
use Random\Engine\Mt19937;
use Random\Randomizer;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$codec = new JsonCodec();
$drawer = new Drawer(20, 10_000);
$repairer = new Repairer();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($codec, $drawer, $repairer): void {
    $random = new Randomizer(new Mt19937(crc32($input)));

    try {
        $draw = $codec->decodeDraw($input);
    } catch (InvalidEncoding) {
        try {
            $rules = $codec->decodeConstraints($input);
        } catch (InvalidEncoding) {
            return;
        }

        $people = [];

        foreach ($rules->forbiddenPairs() as $pair) {
            $people[$pair->giver] = $pair->giver;
            $people[$pair->receiver] = $pair->receiver;
        }

        foreach ($rules->groups() as $group) {
            foreach ($group as $member) {
                $people[$member] = $member;
            }
        }

        $people = array_slice(array_values($people), 0, 40);

        if (count($people) < 2) {
            return;
        }

        foreach (CyclePolicy::cases() as $policy) {
            try {
                $codec->decodeDraw($codec->encodeDraw($drawer->draw($people, $rules, $policy, $random)));
            } catch (NoValidDraw) {
            }
        }

        return;
    }

    $codec->decodeDraw($codec->encodeDraw($draw));

    try {
        $repairer->withdraw($draw, $draw->participants()[0], null, CyclePolicy::SingleCycle, $random);
    } catch (NoValidDraw) {
    }

    if (!$draw->has('late')) {
        $repairer->join($draw, 'late', null, $random);
    }
});
$config->setMaxLen(4096);
