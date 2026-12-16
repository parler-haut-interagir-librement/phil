<?php

declare(strict_types=1);

/*
 * Any bytes read as the page the offer's form names to come back to: the very path when it stays on the site, `/`
 * otherwise; never an address a browser would read as another host, nor a control character in the `Location` header.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $target = OfferGuard::target($input);

    if ($target !== $input && '/' !== $target) {
        throw new LogicException('The target is neither the path sent nor the home page.');
    }

    if (!str_starts_with($target, '/') || str_starts_with($target, '//') || str_starts_with($target, '/\\')) {
        throw new LogicException('The target leaves the site.');
    }

    if (1 === preg_match('/[\x00-\x1F\x7F]/', $target)) {
        throw new LogicException('The target holds a control character.');
    }

    $location = new RedirectResponse($target, Response::HTTP_SEE_OTHER)->headers->get('Location');

    if ($location !== $target) {
        throw new LogicException('The redirection does not go to the target.');
    }
});
