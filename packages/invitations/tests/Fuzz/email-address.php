<?php

declare(strict_types=1);

/*
 * The email address reader on any bytes: it reads an address or refuses it with InvalidInvitation, nothing else; an
 * address read is at most 254 bytes, holds one "@", and reads back to itself.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Invitations\EmailAddress;
use Phil\Invitations\Exception\InvalidInvitation;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $address = EmailAddress::of($input);
    } catch (InvalidInvitation) {
        return;
    }

    $written = $address->toString();

    if (strlen($address->local) > EmailAddress::MAX_LOCAL_LENGTH || 1 !== substr_count($written, '@')) {
        throw new LogicException('An address read breaks its own bounds.');
    }

    if (EmailAddress::of($written)->toString() !== $written) {
        throw new LogicException('An address read does not read back to itself.');
    }
});
