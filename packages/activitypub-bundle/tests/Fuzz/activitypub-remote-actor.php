<?php

declare(strict_types=1);

/*
 * The reading of an actor of another server, on documents nobody wrote: it refuses with InvalidDocument, or gives the actor
 * of the address it was read at, whose key is its own.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $address = 'https://remote.example/users/bob';

    try {
        $actor = RemoteActor::fromDocument(Document::decode($input), $address);
    } catch (InvalidDocument) {
        return;
    }

    if ($actor->id->value !== $address || ($actor->publicKey?->owner->value ?? $address) !== $address) {
        throw new LogicException('An actor, or its key, passes for another.');
    }
});
