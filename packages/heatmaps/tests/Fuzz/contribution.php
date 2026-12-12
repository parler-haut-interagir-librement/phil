<?php

declare(strict_types=1);

/*
 * Any bytes sent as a contribution: refused with InvalidContribution alone, or read into a path, at most the allowed
 * clicks, each two fractions of the page, and a scroll band of the page.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Heatmaps\ContributionJson;
use Phil\Heatmaps\Exception\InvalidContribution;
use Phil\Heatmaps\Point;
use Phil\Heatmaps\ScrollBand;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$json = new ContributionJson(maxBytes: 4_096, maxClicks: 10);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($json): void {
    try {
        $contribution = $json->decode($input);
    } catch (InvalidContribution) {
        return;
    }

    if (!str_starts_with($contribution->path, '/') || count($contribution->clicks) > 10) {
        throw new LogicException('A contribution is read past its limits.');
    }

    foreach ($contribution->clicks as $click) {
        if (!Point::isFraction($click->x) || !Point::isFraction($click->y)) {
            throw new LogicException('A click is read outside the page.');
        }
    }

    if ($contribution->scroll instanceof ScrollBand && ($contribution->scroll->index < 0 || $contribution->scroll->index > ScrollBand::DEEPEST)) {
        throw new LogicException('A scroll depth is read outside the page.');
    }
});
