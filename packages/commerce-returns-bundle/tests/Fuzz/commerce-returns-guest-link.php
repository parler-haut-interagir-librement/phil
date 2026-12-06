<?php

declare(strict_types=1);

/*
 * The reading of guest return links nobody signed: each input gives the number of an order only when it is the token
 * signed for it, and `null` otherwise — never an exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CommerceReturnsBundle\Application\GuestReturnLinks;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$links = new GuestReturnLinks(str_repeat('k', 32));
$at = new DateTimeImmutable('@1700000000');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($links, $at): void {
    $number = $links->verify($input, $at);

    if (null !== $number && $links->sign($number, new DateTimeImmutable('@'.explode('.', $input)[1])) !== $input) {
        throw new LogicException('A token that is not the one signed was taken.');
    }
});
