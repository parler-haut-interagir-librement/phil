<?php

declare(strict_types=1);

/*
 * What a visitor's search form hands the bundle, as any string: an area and a wanted choice. An area is read or refused
 * with InvalidListing, nothing else; one read admits a listing posted in that same area, whatever its case, and never
 * an online listing unless asked. A choice is read or refused the same way, and a criterion read meets itself.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Location;
use Phil\MatchmakingBundle\Domain\PartnerQuery;
use Phil\MatchmakingBundle\Domain\PlacePreference;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $near = PlacePreference::near($input);

        if (!$near->admits(Location::area($input)) || !$near->admits(Location::area(mb_strtoupper($input, 'UTF-8'))) || $near->admits(Location::online())) {
            throw new LogicException('An area read does not admit the listings of that area alone.');
        }

        if (!PlacePreference::nearOrOnline($input)->admits(Location::online())) {
            throw new LogicException('An area or online does not admit an online listing.');
        }
    } catch (InvalidListing) {
    }

    try {
        $wanted = Criteria::of([Criterion::choice('system', [$input])]);

        if (!$wanted->meets($wanted) || 1 !== count(new PartnerQuery($wanted, PlacePreference::online(), 1)->wanted->all())) {
            throw new LogicException('A wanted choice does not meet itself.');
        }
    } catch (InvalidListing) {
    }
});
