<?php

declare(strict_types=1);

/*
 * The successor of a withdrawn product as a row keeps it, on text nobody wrote: whatever it reads, it is refused, or
 * read back as written — a SKU, a path of the site that never names another host, or gone —; and nothing throws.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $successor = Successor::fromString($input);

    if (!$successor instanceof Successor) {
        return;
    }

    if ($successor->toString() !== $input) {
        throw new LogicException('A successor was read otherwise than written.');
    }

    $path = $successor->path;

    if (null !== $path && (!str_starts_with($path, '/') || str_starts_with($path, '//') || 1 === preg_match('/[\x00-\x20\x7F-\xFF\\\\]/', $path))) {
        throw new LogicException('A successor names a path of another site, or one badly written.');
    }
});
$config->setMaxLen(300);
