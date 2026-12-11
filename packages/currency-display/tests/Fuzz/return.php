<?php

declare(strict_types=1);

/*
 * Any page to go back to after the currency menu: the very path when it stays on the site, the home otherwise, never
 * a path a browser could read as another host.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CurrencyDisplay\Http\CurrencyChoiceController;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $path = CurrencyChoiceController::returnPath($input);

    if ('/' !== $path && $path !== $input) {
        throw new LogicException('The path was changed rather than kept or refused.');
    }

    // What a browser reads once it has dropped the tabs and line breaks, and turned `\` into `/`.
    $read = str_replace('\\', '/', (string) preg_replace('/[\t\r\n]/', '', $path));

    if (!str_starts_with($read, '/') || str_starts_with($read, '//')) {
        throw new LogicException('A path that leaves the site was kept: '.$path);
    }

    $parts = parse_url('https://site.test'.$path);

    if (false !== $parts && 'site.test' !== ($parts['host'] ?? null)) {
        throw new LogicException('A path that names another host was kept: '.$path);
    }
});
