<?php

declare(strict_types=1);

/*
 * The bounded reader of a request body: on any first line, a word that picks a ceiling and a Content-Length, and on
 * the rest, a body — the body itself when it fits and nothing declares more, RequestBodyTooLarge otherwise, never
 * another exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Symfony\Component\HttpFoundation\Request;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    [$first, $body] = explode("\n", $input, 2) + ['', ''];
    [$ceiling, $length] = explode(' ', $first, 2) + ['', null];
    $maxBytes = 1 + crc32($ceiling) % 4096;

    $declaresMore = false;

    if (null !== $length && 1 === preg_match('/^[0-9]+$/D', $length)) {
        $digits = ltrim($length, '0');
        $declaresMore = strlen($digits) > 18 || (int) $digits > $maxBytes;
    }

    $server = null === $length ? [] : ['CONTENT_LENGTH' => $length];

    try {
        $read = RequestBody::read(Request::create('https://example.com/', 'POST', [], [], [], $server, $body), $maxBytes);
    } catch (RequestBodyTooLarge $requestBodyTooLarge) {
        if ($requestBodyTooLarge->maxBytes !== $maxBytes || (!$declaresMore && strlen($body) <= $maxBytes)) {
            throw new LogicException(sprintf('A body of %d bytes was refused under a ceiling of %d.', strlen($body), $maxBytes), $requestBodyTooLarge->getCode(), $requestBodyTooLarge);
        }

        return;
    }

    if ($declaresMore || $read !== $body) {
        throw new LogicException(sprintf('A body of %d bytes was read as %d bytes under a ceiling of %d.', strlen($body), strlen($read), $maxBytes));
    }
});
$config->setMaxLen(8192);
