<?php

declare(strict_types=1);

/*
 * The Authentication-Results fields a hostile sender writes, read without an error: every result kept has a method
 * and a result of its token characters, in lowercase, a domain that is a domain name or none, and there are 64 at
 * most; the verdict for the domain the input names is one of the three.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\InboundMailBundle\Domain\Address;
use Phil\InboundMailBundle\Domain\Authentication\AuthenticationResults;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $authentication = AuthenticationResults::read(explode("\n", $input), ['mx.example.com']);

    if (count($authentication->results) > AuthenticationResults::MAX_RESULTS) {
        throw new LogicException('More results than the bound.');
    }

    foreach ($authentication->results as $result) {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/D', $result->method) || 1 !== preg_match('/^[a-z]{1,16}$/D', $result->result)) {
            throw new LogicException('A result kept is not of token characters in lowercase.');
        }

        if (null !== $result->domain && !Address::isDomain($result->domain)) {
            throw new LogicException('A domain kept is not a domain name.');
        }
    }

    $authentication->verdict('example.org');
    $authentication->verdict(null);
});
$config->setMaxLen(4096);
