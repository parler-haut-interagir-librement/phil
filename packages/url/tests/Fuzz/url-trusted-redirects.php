<?php

declare(strict_types=1);

/*
 * Redirects after a form: on any target, TrustedRedirects::target() gives null or an address on the page's own origin
 * or on the trusted one, never another; and withoutTracking() keeps an address on its origin, path and fragment, without
 * a parameter that tracks. Never an exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Url\TrackingParameters;
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$redirects = new TrustedRedirects(['https://shop.example.com']);
$page = Url::fromString('https://example.com/members/login?next=x');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($redirects, $page): void {
    $target = $redirects->target($input, $page);

    if ($target instanceof Url && !in_array($target->origin(), ['https://example.com', 'https://shop.example.com'], true)) {
        throw new LogicException(sprintf('"%s" sends the visitor to %s.', $input, $target->toString()));
    }

    if (!$target instanceof Url) {
        return;
    }

    $clean = $target->withoutTracking();

    if ($clean->origin() !== $target->origin() || $clean->path !== $target->path || $clean->fragment !== $target->fragment) {
        throw new LogicException(sprintf('"%s" became "%s" without its tracking.', $target->toString(), $clean->toString()));
    }

    foreach (explode('&', $clean->query ?? '') as $parameter) {
        if (TrackingParameters::shared()->tracks(explode('=', $parameter)[0])) {
            throw new LogicException(sprintf('"%s" kept the tracking parameter "%s".', $clean->toString(), $parameter));
        }
    }
});
$config->setMaxLen(4096);
