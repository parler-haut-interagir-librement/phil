<?php

declare(strict_types=1);

use Phil\WebmentionBundle\Application\AuthorMentions;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Application\Sending\Sender;
use Phil\WebmentionBundle\Application\Source\SourcePage;
use Phil\WebmentionBundle\Application\Verifier;
use Phil\WebmentionBundle\Infrastructure\Comments\RepliesAsComments;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        'words' => ['webmention', 'Webmention', 'Webmentions', 'fuzzé', 'Bridgy'],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'deptrac' => [
        // The store and its table read and write through Doctrine DBAL; the pages of other sites are read by PHP's
        // HTML5 parser, in the core of PHP since 8.4.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*', '^Dom\\\\.*'],
    ],
    'fuzz' => [
        // The reader of a Link header and the reading of a source page — its links, its h-entry, the text kept —, on
        // headers and pages nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'webmention-link-header' => 'tests/Fuzz/webmention-link-header.php',
            'webmention-source-page' => 'tests/Fuzz/webmention-source-page.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // SafeHttpClient::reset() forgets the addresses its guard resolved, for a worker between messages: the
            // client is final, and no read of a test depends on what an earlier one resolved.
            'MethodCallRemoval' => [
                'ignore' => [Verifier::class.'::verifyDue', Sender::class.'::sendFor'],
            ],
            // The answer of an endpoint is not read, only its status: a rule that reads its plain text body, or every
            // body, changes the bytes held, not the result.
            'ArrayItemRemoval' => [
                'ignore' => [Sender::class.'::send'],
            ],
            // preg_replace answers null only when PCRE fails, and the text is valid UTF-8 after mb_scrub(): the cast
            // only satisfies the type of the next call.
            'CastString' => [
                'ignoreSourceCodeByRegex' => ['\\$text = \\(string\\) preg_replace\\(.*'],
            ],
            // The date is trimmed before it is matched: no newline can end it, so `$` with or without /D matches the
            // same values.
            'PregMatchRemoveFlags' => [
                'ignore' => [SourcePage::class.'::published'],
            ],
            // A generator that yields without keys numbers them from 0: kept or not, they are the keys of a list.
            'FalseValue' => [
                'ignore' => [AuthorMentions::class.'::of'],
            ],
            // SQLite gives the attempts as an integer: the cast is for a driver that gives numbers as strings.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => ['default => \\(int\\) \\$attempts,'],
            ],
            // A mention without an attempt has 0 of them, below the 1 of any other: -1 gives the same order.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => ['\\$turn = fn \\(Mention \\$mention\\): array => .*'],
            ],
            // `$placed` is read by isset() only: a mention marked false is as placed as one marked true.
            'TrueValue' => [
                'ignore' => [Mentions::class.'::branch'],
            ],
            // The comment just written is the newest of its discussion: keeping only the author's is a guard should
            // comments-bundle ever order them otherwise, not a different result.
            'UnwrapArrayFilter' => [
                'ignore' => [RepliesAsComments::class.'::write'],
            ],
        ],
    ],
];
