<?php

declare(strict_types=1);

/*
 * Replaces data/dictionaries/passwords.php with the first 3 000 distinct entries of a measured list of SecLists:
 *
 *     php bin/import-common-passwords.php path/to/SecLists Passwords/Common-Credentials/10k-most-common.txt
 *
 * The path is a git checkout of https://github.com/danielmiessler/SecLists (MIT); its commit and the copyright line of
 * its LICENSE go in the notice at the top of the file, and the LICENSE itself beside it, as the MIT licence asks of
 * copies. The file is replaced only once the new one is written whole.
 */

use Phil\Passwords\Data\CommonPasswordsImporter;

// The library's own vendor/, or that of the repository that holds it.
require is_file(__DIR__.'/../vendor/autoload.php') ? __DIR__.'/../vendor/autoload.php' : __DIR__.'/../../../vendor/autoload.php';

$checkout = rtrim($argv[1] ?? '', '/');
$list = ltrim($argv[2] ?? '', '/');

if ('' === $checkout || '' === $list || !is_file($checkout.'/'.$list) || !is_file($checkout.'/LICENSE')) {
    fwrite(\STDERR, "Usage: php bin/import-common-passwords.php path/to/SecLists path/of/the/list/in/SecLists.txt\n");

    exit(1);
}

// The commit HEAD names, read from .git as git writes it: a loose ref, else a line of packed-refs.
$read = static fn (string $path): string => is_file($checkout.'/.git/'.$path) ? trim((string) file_get_contents($checkout.'/.git/'.$path)) : '';
$commit = $read('HEAD');

if (str_starts_with($commit, 'ref: ')) {
    $ref = substr($commit, 5);
    $packed = 1 === preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/m', $read('packed-refs'), $match) ? $match[1] : '';
    $commit = '' !== $read($ref) ? $read($ref) : $packed;
}

$license = file($checkout.'/LICENSE', \FILE_IGNORE_NEW_LINES);
$copyright = array_find(false === $license ? [] : $license, static fn (string $line): bool => str_starts_with(trim($line), 'Copyright'));

if (1 !== preg_match('/\A[0-9a-f]{40}\z/', $commit) || null === $copyright) {
    fwrite(\STDERR, "The checkout needs its git history and a LICENSE with a copyright line.\n");

    exit(1);
}

$lines = (static function () use ($checkout, $list): Generator {
    $file = new SplFileObject($checkout.'/'.$list);

    while (!$file->eof()) {
        yield $file->fgets();
    }
})();

$importer = new CommonPasswordsImporter();
$entries = $importer->select($lines);
$count = CommonPasswordsImporter::COUNT;
$notice = <<<NOTICE
    Entries of the strength estimator, the most common first: the rank of an entry is its position, from 1.
    The first {$count} distinct lowercase entries of {$list} in SecLists,
    https://github.com/danielmiessler/SecLists at {$commit}, under the MIT licence in LICENSE-SecLists:
    {$copyright}
    NOTICE;

$directory = __DIR__.'/../data/dictionaries';
$staging = $directory.'/passwords.php.import';
file_put_contents($staging, $importer->render($entries, $notice));
copy($checkout.'/LICENSE', $directory.'/LICENSE-SecLists');
rename($staging, $directory.'/passwords.php');
printf("%d passwords imported from %s.\n", count($entries), $list);
