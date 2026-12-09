<?php

declare(strict_types=1);

/*
 * The reading of browser answers nobody wrote: each input gives an answer whose client data and authenticator data
 * read, or MalformedInput, never another exception nor a warning. What reads keeps its bounds.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\WebauthnStepUp\Exception\MalformedInput;
use Phil\WebauthnStepUp\Internal\AssertionResponse;
use Phil\WebauthnStepUp\Internal\AuthenticatorData;
use Phil\WebauthnStepUp\Internal\ClientData;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $response = AssertionResponse::parse($input);
        ClientData::parse($response->clientDataJson);
        $data = AuthenticatorData::parse($response->authenticatorData);
    } catch (MalformedInput) {
        return;
    }

    if ('' === $response->credentialId || strlen($response->credentialId) > AssertionResponse::MAX_CREDENTIAL_ID || $data->signCount < 0 || $data->signCount > 0xFFFFFFFF) {
        throw new LogicException('An answer that reads broke a bound.');
    }
});
$config->setMaxLen(4096);
