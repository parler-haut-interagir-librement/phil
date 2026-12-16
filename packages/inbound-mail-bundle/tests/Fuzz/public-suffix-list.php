<?php

declare(strict_types=1);

/*
 * A public suffix list and a domain, the last line of the input: the list is read or refused without another error,
 * the public suffix ends the domain, and the organizational domain, when there is one, is the suffix and one label.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\InboundMailBundle\Domain\Authentication\PublicSuffixList;
use Phil\InboundMailBundle\Domain\Exception\InvalidPublicSuffixList;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $cut = strrpos($input, "\n");
    $domain = false === $cut ? $input : substr($input, $cut + 1);

    try {
        $list = PublicSuffixList::fromString(false === $cut ? '' : substr($input, 0, $cut));
    } catch (InvalidPublicSuffixList) {
        return;
    }

    $lowered = strtolower(rtrim($domain, '.'));
    $suffix = $list->publicSuffix($domain);

    if ($suffix !== $lowered && !str_ends_with($lowered, '.'.$suffix)) {
        throw new LogicException('The public suffix does not end the domain.');
    }

    $organization = $list->organizationalDomain($domain);

    if (null !== $organization && ($organization !== $lowered && !str_ends_with($lowered, '.'.$organization) || substr_count($organization, '.') !== substr_count($suffix, '.') + 1)) {
        throw new LogicException('The organizational domain is not the suffix and one label of the domain.');
    }
});
$config->setMaxLen(1024);
