<?php

declare(strict_types=1);

/*
 * A subject a hostile sender writes, its prefixes taken off without an error: the thread subject is valid UTF-8, its
 * white space single and trimmed, and the same as itself once it is not empty.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\InboundMailBundle\Domain\ThreadSubject;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $subject = ThreadSubject::normalize($input);

    if (!mb_check_encoding($subject, 'UTF-8')) {
        throw new LogicException('The thread subject is not UTF-8.');
    }

    if ($subject !== trim($subject) || 1 === preg_match('/\s\s/u', $subject)) {
        throw new LogicException('The thread subject keeps white space it should collapse.');
    }

    if (ThreadSubject::same($input, $input) !== ('' !== $subject)) {
        throw new LogicException('A subject that is not empty is not the same as itself.');
    }
});
$config->setMaxLen(2048);
