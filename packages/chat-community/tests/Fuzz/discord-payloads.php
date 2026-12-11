<?php

declare(strict_types=1);

/*
 * What the Discord API may answer, or a proxy in its place: every reader takes the body or refuses it with
 * UnexpectedResponse, nothing else.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ChatCommunity\Application\Exception\UnexpectedResponse;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordPayloads;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$readers = [
    DiscordPayloads::memberRoles(...),
    static fn (string $body): array => DiscordPayloads::sanctions($body, '1'),
    DiscordPayloads::widget(...),
    DiscordPayloads::id(...),
    DiscordPayloads::userCount(...),
];

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($readers): void {
    foreach ($readers as $read) {
        try {
            $read($input);
        } catch (UnexpectedResponse) {
        }
    }
});
