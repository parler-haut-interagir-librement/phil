<?php

declare(strict_types=1);

/*
 * The filters of the list, read from a query string nobody wrote: whatever it holds, the filter is built without
 * throwing, its category is a word of at most 100 characters, its prices are in order and not negative, and the query
 * string it writes reads back to the same filter.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CommerceStorefrontBundle\Domain\ValueObject\CatalogueFilter;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    // The query string's pairs as a request gives them: names and values decoded, the last of a name kept.
    $query = [];

    foreach (array_slice(explode('&', $input), 0, 16) as $pair) {
        [$name, $value] = explode('=', $pair, 2) + [1 => ''];
        $query[rawurldecode($name)] = rawurldecode($value);
    }

    $filter = CatalogueFilter::fromQuery($query);

    if (null !== $filter->category && (strlen($filter->category) > CatalogueFilter::MAX_CATEGORY_LENGTH || 1 !== preg_match('/^[\w.:-]+$/uD', $filter->category))) {
        throw new LogicException('A category that is no word was kept.');
    }

    if ((null !== $filter->minPrice && $filter->minPrice < 0) || (null !== $filter->maxPrice && $filter->maxPrice < 0)
        || (null !== $filter->minPrice && null !== $filter->maxPrice && $filter->minPrice > $filter->maxPrice)) {
        throw new LogicException('A range of prices out of order, or negative, was kept.');
    }

    if (CatalogueFilter::fromQuery($filter->toQuery()) !== $filter) {
        throw new LogicException('The query string of a filter does not read back to it.');
    }
});
$config->setMaxLen(256);
