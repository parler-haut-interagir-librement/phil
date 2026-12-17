<?php

declare(strict_types=1);

use Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A Symfony lock releases itself when it goes out of scope, at the return of the count or on an exception,
            // and a response cancels itself when it does: the explicit calls only say when.
            'MethodCallRemoval' => [
                'ignoreSourceCodeByRegex' => ['\\$lock\\?->release\\(\\);', '\\$response->cancel\\(\\);'],
            ],
            'UnwrapFinally' => [
                'ignore' => [CacheCounterStore::class.'::hit'],
            ],
            // Either check alone keeps a directory or an unreadable file from being read: file_get_contents() then fails
            // on it too, only with a PHP warning, and the list reads as empty with the same warning of its own.
            'LogicalOr' => [
                'ignore' => [ListFiles::class.'::version'],
            ],
            // PHP 8.5 caches no stat() of a plain file between two calls here, so a file written in place is read again
            // without it; the call stays for the stream wrappers that do cache.
            'FunctionCallRemoval' => [
                'ignoreSourceCodeByRegex' => ['clearstatcache\\(true, \\$file\\);'],
            ],
            // The inode in the version already tells two files of one filesystem apart; the path keeps apart two files
            // of two filesystems that share an inode number, a time and a size, which no test can make.
            'ArrayItemRemoval' => [
                'ignoreSourceCodeByRegex' => ['.*json_encode\\(\\[\\$path, \\$maxEntries, \\$version\\].*'],
            ],
            // Reading two bytes past the bound instead of one refuses the same files: the library refuses any text
            // longer than the bound.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*length: self::MAX_BYTES \\+ 1\\).*'],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
