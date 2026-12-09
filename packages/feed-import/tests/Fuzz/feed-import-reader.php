<?php

declare(strict_types=1);

/*
 * The feed reader on texts nobody wrote: a feed whose entries are within the bound, each with a key no longer than
 * its bound and a link that is a public web address, or UnreadableFeed; never another exception, never an entity
 * expanded.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\FeedImport\Exception\UnreadableFeed;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Feed\ReaderLimits;
use Phil\Url\Url;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new FeedReader(new ReaderLimits(bytes: 8192, entries: 20, contentBytes: 2048));
$base = Url::fromString('https://feeds.example.org/news/feed.xml');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $base): void {
    try {
        $feed = $reader->read($input, $base);
    } catch (UnreadableFeed) {
        return;
    }

    if (count($feed->entries) + count($feed->rejected) > 20) {
        throw new LogicException('More entries than the bound.');
    }

    foreach ($feed->entries as $entry) {
        $key = $entry->key();

        if ('' === $key || strlen($key) > 255 || strlen((string) $entry->summary) > 2048 || strlen((string) $entry->content) > 2048) {
            throw new LogicException('A key or an HTML past its bound.');
        }

        if (null !== $entry->link && !in_array($entry->link->scheme, ['http', 'https'], true)) {
            throw new LogicException('A link that is not a web address.');
        }
    }
});
$config->setMaxLen(8192);
