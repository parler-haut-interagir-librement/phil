<?php

declare(strict_types=1);

/*
 * The reading of the text of an activity, on bodies nobody wrote: it refuses with InvalidDocument, or gives a text of the
 * server of its author whose mentions are https addresses.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $note = Note::fromActivity(Activity::fromArray(Document::decode($input)), new DateTimeImmutable('2026-12-07 12:00:00 UTC'));
    } catch (InvalidDocument) {
        return;
    }

    if (!$note instanceof Note) {
        return;
    }

    if ($note->id->host !== $note->author->host) {
        throw new LogicException('A text of another server than its author was accepted.');
    }

    foreach (array_keys($note->mentions) as $address) {
        if (1 !== preg_match('~^https://|^http://localhost[:/]~', (string) $address)) {
            throw new LogicException(sprintf('The mention "%s" is not https.', $address));
        }
    }
});
