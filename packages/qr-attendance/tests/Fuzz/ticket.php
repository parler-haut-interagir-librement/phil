<?php

declare(strict_types=1);

/*
 * The ticket reader on bytes nobody signed: the input is read as a payload, which reads nothing or a credential that
 * writes back to the same bytes, and as a code, which the resolver refuses without an error unless it is the code of
 * the fixed key the target signs with.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\Exception\InvalidCheckin;
use Phil\QrAttendance\Ticket\SignedTicketResolver;
use Phil\QrAttendance\Ticket\SigningKey;
use Phil\QrAttendance\Ticket\TicketPayload;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$resolver = new SignedTicketResolver([SigningKey::fromSecretKey('k1', sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair(str_repeat("\x01", 32))))->verifyingKey()]);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($resolver): void {
    $credential = TicketPayload::decode($input);
    if ($credential instanceof Credential && TicketPayload::encode($credential) !== $input) {
        throw new LogicException('A payload read does not write back to its bytes.');
    }

    try {
        $code = CredentialCode::of($input);
    } catch (InvalidCheckin) {
        // Not a code a device can read.
        return;
    }

    if ($resolver->resolve($code) instanceof Credential) {
        throw new LogicException('A code nobody signed was read.');
    }
});
