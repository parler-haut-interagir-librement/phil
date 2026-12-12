<?php

declare(strict_types=1);

/*
 * Any bytes read as a stored desk: refused with InvalidAccreditation, or read into a desk whose writing reads back to
 * the same writing, whose badges are each held once, and whose counts add up to its requests.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Format\PressDeskJson;
use Phil\PressAccreditation\View\Badge;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $desk = PressDeskJson::decode($input);
    } catch (InvalidAccreditation) {
        return;
    }

    $written = PressDeskJson::encode($desk);

    if (PressDeskJson::encode(PressDeskJson::decode($written)) !== $written) {
        throw new LogicException('A desk does not read back as it was written.');
    }

    $numbers = array_map(static fn (Badge $badge): int => $badge->number, $desk->badges());

    if (count(array_unique($numbers)) !== count($numbers) || max([0, ...$numbers]) > $desk->badgesIssued) {
        throw new LogicException('A badge is held twice, or was not issued.');
    }

    if (array_sum($desk->counts()) !== count($desk->requests)) {
        throw new LogicException('The counts do not add up to the requests.');
    }
});
