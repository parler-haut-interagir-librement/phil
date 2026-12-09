<?php

declare(strict_types=1);

/*
 * The rewriting of links in texts nobody wrote: each input gives a text and the addresses left, never an exception
 * nor a warning. Without a target the text is unchanged; every address rewritten becomes the target's, and every
 * address left is on the source site.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContentTransfer\LinkRewriter;
use Phil\ContentTransfer\Origin;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$origin = new Origin('site', ['https://site.example', 'https://cdn.site.example/up']);
$rewriter = new LinkRewriter($origin);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($origin, $rewriter): void {
    [$same, $left] = $rewriter->rewrite($input, []);

    if ($same !== $input) {
        throw new LogicException('A text without targets changed.');
    }

    foreach ($left as $address) {
        if (null === $origin->keyOf($address) && 0 === preg_match('#^https?://(cdn\.)?site\.example#i', $address)) {
            throw new LogicException('An address left is not on the source site.');
        }
    }

    $keys = [];

    foreach ($left as $address) {
        $key = $origin->keyOf($address);

        if (null !== $key) {
            $keys[$key] = 'https://target.example/x';
        }
    }

    [, $after] = $rewriter->rewrite($input, $keys);

    foreach ($after as $address) {
        if (isset($keys[(string) $origin->keyOf($address)])) {
            throw new LogicException('An address with a target was left.');
        }
    }
});
$config->setMaxLen(4096);
