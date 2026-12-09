<?php

declare(strict_types=1);

/*
 * The reading of WebDAV answers nobody wrote: each input is read as the answer of a synchronization report and of a
 * multiget report. Each gives a page or cards, or CardDavError, never another exception nor a warning, and every path
 * read stays in the address book.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContactSync\AddressBook;
use Phil\ContactSync\CardDavClient;
use Phil\ContactSync\Credentials;
use Phil\ContactSync\Exception\CardDavError;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$book = new AddressBook('https://dav.example.com/books/ada/', Credentials::bearer('token'));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($book): void {
    $client = new CardDavClient(new MockHttpClient(static fn (): MockResponse => new MockResponse($input, ['http_code' => 207])));
    $paths = [];

    try {
        $page = $client->changes($book);
        $paths = [...array_keys($page->changed), ...$page->removed];
    } catch (CardDavError) {
    }

    try {
        foreach ($client->cards($book, ['/books/ada/a.vcf']) as $card) {
            $paths[] = $card->href;
        }
    } catch (CardDavError) {
    }

    foreach ($paths as $path) {
        if (!str_starts_with((string) $path, '/books/ada/')) {
            throw new LogicException('A path read leaves the address book.');
        }
    }
});
$config->setMaxLen(4096);
