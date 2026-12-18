<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // The Authentication-Results a hostile sender writes: read without an error, every result well formed.
        // The text of a reply, cut without an error to a part of itself.
        // A subject's prefixes taken off, its spaces collapsed; a public suffix list read or refused, its suffixes
        // and organizational domains ending the domain.
        'targets' => [
            'authentication-results' => 'tests/Fuzz/authentication-results.php',
            'reply-extractor' => 'tests/Fuzz/reply-extractor.php',
            'thread-subject' => 'tests/Fuzz/thread-subject.php',
            'public-suffix-list' => 'tests/Fuzz/public-suffix-list.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // Only a message of exactly one author is read for its author: reading three From mailboxes instead of
            // two tells one from several just the same; a forwarded message keeps its first author, whether one or two
            // are read. The text of a reply is cut to its first lines: splitting one line further before the slice
            // keeps the same lines. A public suffix list one byte over its ceiling is refused as one two bytes over.
            // The temporary file of the filesystem store is linked into place, then removed: its name only has to be
            // unique in its directory, and no one sees it.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*mailboxes\\(\'From\', [12]\\).*',
                '.*self::MAX_LINES \\+ 1.*',
                '.*self::MAX_BYTES \\+ 1.*',
                '.*random_bytes\\(8\\).*',
            ]],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*random_bytes\\(8\\).*']],
            'Concat' => ['ignoreSourceCodeByRegex' => ['.*random_bytes\\(8\\).*']],
            'ConcatOperandRemoval' => ['ignoreSourceCodeByRegex' => ['.*random_bytes\\(8\\).*']],
            // An address already normalized holds an at sign, so the position strrpos() gives is never false. The
            // timestamp of Mailgun is all digits, which arithmetic reads as the same integer.
            'CastInt' => ['ignoreSourceCodeByRegex' => [
                '.*\\(int\\) strrpos\\(\\$address, \'@\'\\).*',
                '.*\\(int\\) \\$timestamp\\).*',
            ]],
            // Sets are tested with isset(), which a value of false passes just as well.
            'TrueValue' => ['ignoreSourceCodeByRegex' => [
                '.*\\$(exceptions|wildcards|rules)\\[\\$name\\] = true;.*',
                '.*\\$this->processed\\[\\$key\\] = true;.*',
            ]],
            // RawMessage numbers the envelope recipients again as it normalizes them.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => ['.*\\$recipients = .*array_values\\(array_filter\\(.*']],
        ],
    ],
    'psalm' => [
        'suppress' => [
            // fetch() only reads an address of Amazon SNS: certificate() and confirm() check it against AMAZON_HOST,
            // scheme and host anchored, before the request.
            'TaintedSSRF' => ['src/Infrastructure/Webhook/SesRequestParser.php'],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
