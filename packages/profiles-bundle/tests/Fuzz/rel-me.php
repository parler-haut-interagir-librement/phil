<?php

declare(strict_types=1);

/*
 * The reader of the `rel="me"` links on any HTML: it returns, without an error, at most 500 distinct web addresses on
 * public hosts, each read again the same by phil/url; a page that links to an address by `rel="me"` is found to link
 * back to it.
 *
 * The input is the HTML itself. Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's
 * `$config`.
 */

use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\Url\Url;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $page = Url::fromString('https://blog.example/post/1');
    $links = RelMe::links($input, $page);

    if (count($links) > RelMe::MAX_LINKS) {
        throw new LogicException('The reader keeps more links than its bound.');
    }

    $seen = [];

    foreach ($links as $link) {
        $text = $link->toString();

        if (isset($seen[$text]) || Url::fromString($text)->toString() !== $text) {
            throw new LogicException('A link is kept twice, or does not read back the same.');
        }

        $seen[$text] = true;
    }

    if ([] !== $links && !RelMe::linksBack($input, $page, $links[0])) {
        throw new LogicException('A page does not link back to its own first link.');
    }
});
