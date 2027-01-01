<?php

declare(strict_types=1);

/*
 * What Microsoft says of a person, read from JSON nobody wrote: an identity within its bounds, its address never verified, or
 * Refused. Never another exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftClaims;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$mapper = new MicrosoftClaims(new MicrosoftSettings('client', requestProfile: true));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($mapper): void {
    $user = json_decode($input, true, 32);

    if (!is_array($user)) {
        return;
    }

    try {
        $identity = $mapper->identity($user);
    } catch (Refused) {
        return;
    }

    if (1 !== preg_match('/^[0-9a-f-]{36}:[0-9a-f-]{36}$/D', $identity->subject)) {
        throw new LogicException('An identity was read with a subject out of its bounds.');
    }

    if ($identity->emailVerified || strlen($identity->email ?? '') > MicrosoftClaims::MAX_EMAIL_LENGTH) {
        throw new LogicException('An address was trusted, or read out of its bounds.');
    }

    if (null !== $identity->displayName && (!mb_check_encoding($identity->displayName, 'UTF-8') || mb_strlen($identity->displayName) > MicrosoftClaims::MAX_NAME_LENGTH)) {
        throw new LogicException('A name was read out of its bounds.');
    }
});
$config->setMaxLen(8192);
