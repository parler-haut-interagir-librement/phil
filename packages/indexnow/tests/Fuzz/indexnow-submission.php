<?php

declare(strict_types=1);

/*
 * A key, a host and addresses from any JSON, as configuration and the events give them, read into a submission: each
 * part is read or refused with InvalidIndexNow or the address's own exception, nothing else; a submission read holds
 * 1 to 10 000 addresses, each once, all on its host, and its body encodes as JSON.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Indexnow\Submission;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $decoded = json_decode($input, true, 8, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($decoded) || !is_string($decoded['key'] ?? null) || !is_string($decoded['host'] ?? null) || !is_array($decoded['urls'] ?? null)) {
        return;
    }

    try {
        $location = is_string($decoded['location'] ?? null) ? Url::fromString($decoded['location']) : null;
        $site = new Site($decoded['host'], new Key($decoded['key'], $location));
        $urls = [];

        foreach ($decoded['urls'] as $url) {
            if (is_string($url)) {
                $urls[] = Url::fromString($url);
            }
        }

        $submission = new Submission($site, $urls);
    } catch (InvalidIndexNow|InvalidUrl) {
        return;
    }

    $count = count($submission->urls);

    if ($count < 1 || $count > Submission::MAX_URLS || count(array_unique($submission->urls)) !== $count) {
        throw new LogicException('A submission read holds a number of addresses out of its bounds, or one twice.');
    }

    foreach ($submission->urls as $url) {
        if (Url::fromString($url)->host !== $site->host) {
            throw new LogicException('A submission read holds an address of another host.');
        }
    }

    json_encode($submission->toArray(), \JSON_THROW_ON_ERROR);
});
