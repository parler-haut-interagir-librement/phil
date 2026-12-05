<?php

declare(strict_types=1);

/*
 * The reading of claims and of a `user` field nobody wrote, decoded from JSON: as the claims of an Apple ID token, an
 * identity or Refused, its subject a printable string of at most 255 bytes, its address trusted only on Apple's
 * authority, and its name — read from the input itself as the `user` field — valid UTF-8, without control or format
 * characters, 200 characters at most. Never another exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\IdentityProviderAppleBundle\Application\AppleClaims;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderBundle\Application\Exception\Refused;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$mapper = new AppleClaims(new AppleSettings('com.example.web', 'ABCDE12345', 'FGHIJ67890'));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($mapper): void {
    $claims = json_decode($input, true, 32);

    if (!is_array($claims)) {
        return;
    }

    try {
        $identity = $mapper->identity($claims, $input);
    } catch (Refused) {
        return;
    }

    if (1 !== preg_match('/^[\x21-\x7e]{1,255}$/D', $identity->subject)) {
        throw new LogicException('An identity was read with a subject out of its bounds.');
    }

    $domain = null === $identity->email ? '' : strtolower(substr($identity->email, (int) strrpos($identity->email, '@') + 1));

    if ($identity->emailVerified && !in_array($domain, AppleSettings::AUTHORITATIVE_DOMAINS, true)) {
        throw new LogicException('An address was trusted without Apple being its authority.');
    }

    $name = $identity->displayName;

    if (null !== $name && (!mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > AppleClaims::MAX_NAME_LENGTH || 1 === preg_match('/[\p{Cc}\p{Cf}]/u', $name))) {
        throw new LogicException('A name was read out of its bounds.');
    }
});
$config->setMaxLen(8192);
