<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'config', 'tests'],
    'docs' => [
        'translations' => 'blocking',
        'words' => ['activitypub', 'cavage', 'ActivityPub', 'WebFinger', 'Fediverse', 'Fédivers', 'Mastodon', 'Lemmy', 'Mbin', 'GoToSocial', 'inbox', 'inboxes', 'outbox', 'sharedInbox', 'fuzzé', 'fuzzés', 'libsodium'],
    ],
    'twig' => ['paths' => ['templates']],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The readers of the signature headers, old and new, and those of an activity, of its text and of an actor of
        // another server, on headers and documents nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'activitypub-signature-header' => 'tests/Fuzz/activitypub-signature-header.php',
            'activitypub-message-signature' => 'tests/Fuzz/activitypub-message-signature.php',
            'activitypub-activity' => 'tests/Fuzz/activitypub-activity.php',
            'activitypub-note' => 'tests/Fuzz/activitypub-note.php',
            'activitypub-remote-actor' => 'tests/Fuzz/activitypub-remote-actor.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // The length OpenSSL gives a key when none is asked: written down so that its configuration does not decide.
            'ArrayItemRemoval' => [
                'ignoreSourceCodeByRegex' => [".*'private_key_bits' => self::BITS.*"],
            ],
            // The spread of the retries is random: no test sees one second of it.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*random_int\\(0, intdiv\\(\\$wait, 10\\)\\).*'],
            ],
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*random_int\\(0, intdiv\\(\\$wait, 10\\)\\).*'],
            ],
            // A WHATWG URL of the https scheme always has a host: the throw after `??` is never reached, and only
            // gives the type a string.
            'Throw_' => [
                'ignoreSourceCodeByRegex' => ['\\$host = \\$url->getAsciiHost\\(\\) \\?\\? throw .*'],
            ],
        ],
    ],
];
