<?php

declare(strict_types=1);

/*
 * A keep-alive token, read strictly: any input is refused with null alone, never with an error; a token that is read
 * names a valid account and is the very token signed for that claim. Any input taken as an account identifier is
 * signed and read back the same, or refused with InvalidAccount alone.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\KeepAliveClaim;
use Phil\AccountLifecycle\KeepAliveTokens;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$tokens = new KeepAliveTokens(['fuzz-key-0123456789abcdef0123456789']);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($tokens): void {
    $claim = $tokens->verify($input);

    if ($claim instanceof KeepAliveClaim && $tokens->issue($claim->accountId, $claim->warnedAt) !== $input) {
        throw new LogicException('A token read is not the token signed for its claim.');
    }

    $at = new DateTimeImmutable('@'.(strlen($input) * 86_400));

    try {
        $token = $tokens->issue($input, $at);
    } catch (InvalidAccount) {
        return;
    }

    if (strlen($token) > KeepAliveTokens::MAX_LENGTH) {
        throw new LogicException('A token is longer than its bound.');
    }

    $read = $tokens->verify($token);

    if (!$read instanceof KeepAliveClaim || $read->accountId !== $input || $read->warnedAt->getTimestamp() !== $at->getTimestamp()) {
        throw new LogicException('A signed token is not read back the same.');
    }
});
$config->setMaxLen(512);
