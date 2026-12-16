<?php

declare(strict_types=1);

/*
 * The text of a reply, cut without an error: the reply is the whole text trimmed, or a trimmed beginning of it once
 * its line breaks are made line feeds; it is never longer than the text.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\InboundMailBundle\Domain\ReplyExtractor;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $reply = ReplyExtractor::extract($input);
    $normalized = str_replace(["\r\n", "\r"], "\n", $input);

    if ($reply !== trim($input) && !str_starts_with(ltrim($normalized), $reply)) {
        throw new LogicException('The reply is neither the whole text nor its beginning.');
    }

    if (strlen($reply) > strlen($input)) {
        throw new LogicException('The reply is longer than the text.');
    }
});
$config->setMaxLen(4096);
