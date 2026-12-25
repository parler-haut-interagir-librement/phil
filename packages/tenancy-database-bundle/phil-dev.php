<?php

declare(strict_types=1);

use Phil\TenancyDatabaseBundle\Infrastructure\Credentials\CredentialSeal;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveLocks;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        // The name of the cryptographic library, of a cluster of MySQL, and the French for a connection pooler.
        'words' => ['libsodium', 'Galera', 'regroupeur'],
    ],
    'infection' => [
        'mutators' => [
            // A failure with no exit code that did not time out cannot be built: a process that is not running has
            // one, a signal gives 128 and more, and a timeout is told apart before. The fallback only tells PHPStan so.
            // And the last wait of the processes, after the grace period: `stop()` signals and waits at least once, then
            // kills, so that a timeout of 0 or of -1 is a deadline already past and gives the same kill.
            // The placeholders of an upsert are joined by `implode()`, which reads the values of the list, never its
            // keys: a list that starts at 1 or at -1 gives the same statement.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$result->exitCode \\?\\? -1.*',
                    '.*\\$process->stop\\(0\\);.*',
                    '.*array_fill\\(0, \\\\count\\(\\$row\\), .\\?.\\).*',
                ],
            ],
            // See `DecrementInteger`, the exit code and the placeholders. And a JSON document of credentials is flat, with every value checked to be a
            // scalar: a deeper limit refuses the same values, a line later, with the same message.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$result->exitCode \\?\\? -1.*',
                    '.*json_decode\\(\\$plain, true, 2, .*',
                    '.*array_fill\\(0, \\\\count\\(\\$row\\), .\\?.\\).*',
                ],
            ],
            // Wiping the plain text of the credentials from memory leaves nothing a test, or any caller, can read back.
            // The runner sleeps between two looks at its processes: without the sleep, it looks at them in a tight loop
            // and the results are the same, only sooner by microseconds. The shutdown function of the runs only runs
            // when a fatal error ends the process: the integration test MigrationStopTest ends a console that way and
            // checks that no migration outlives it; the unit suite, which Infection replays, cannot.
            'FunctionCallRemoval' => [
                'ignoreSourceCodeByRegex' => [
                    '.*sodium_memzero\\(\\$plain\\);.*',
                    '.*usleep\\(self::POLL_MICROSECONDS\\);.*',
                    '.*register_shutdown_function\\(self::stopAll\\(\\.\\.\\.\\)\\);.*',
                ],
            ],
            // The shutdown function registered once per process: registered at each run instead, the later ones find
            // no run left to stop, and no test can count the shutdown functions of a process; never registered, only a
            // fatal error tells, which MigrationStopTest, outside the unit suite, ends a console with.
            'LogicalNot' => [
                'ignoreSourceCodeByRegex' => ['.*if \\(!self::\\$guarded\\) \\{.*'],
            ],
            // The grace period ends on the clock, read between two looks 10 ms apart: it never lands on the deadline
            // itself, so waiting until it or just past it cannot be told apart.
            'LessThan' => [
                'ignoreSourceCodeByRegex' => ['.*microtime\\(true\\) < \\$deadline.*'],
            ],
            // The same wiping, in a `finally`.
            'UnwrapFinally' => [
                'ignore' => [CredentialSeal::class.'::open'],
            ],
            'Finally_' => [
                'ignore' => [CredentialSeal::class.'::open'],
            ],
            // The sleep of the runner only while a process runs, or only while none does: the same results, later or
            // sooner by microseconds.
            'NotIdentical' => [
                'ignoreSourceCodeByRegex' => ['.*if \\(\\[\\] !== \\$running\\) \\{.*'],
            ],
            // The arguments of the PHP the finder gives are those of phpdbg alone: the same executable, from the command
            // line, with or without them.
            'FalseValue' => [
                'ignoreSourceCodeByRegex' => ['.*new PhpExecutableFinder\\(\\)->find\\(false\\);.*'],
            ],
            // The set of tables a table references holds its keys alone: the ordering reads them with `array_diff_key()`
            // and `[] === $targets`, never their values.
            // See `LogicalNot`.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$referenced\\[\\$target\\] = true;.*',
                    '.*self::\\$guarded = true;.*',
                ],
            ],
            // The unit suite has no server: TenantDatabasesTests, outside it, takes the lock of MySQL and of PostgreSQL.
            'MatchArmRemoval' => [
                'ignore' => [MoveLocks::class.'::serverStore'],
            ],
            // Whether the console and the process components are installed: the development environment has both, so
            // that only one of them missing cannot be told from none.
            'LogicalOr' => [
                'ignoreSourceCodeByRegex' => ['.*!class_exists\\(ConsoleEvents::class\\) \\|\\| !class_exists\\(Process::class\\).*'],
            ],
        ],
    ],
    'fuzz' => [
        // The readers of what nobody controls, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            // The sealed credentials of a dedicated database, as a row of the application's table holds them.
            'sealed-credentials' => 'tests/Fuzz/sealed-credentials.php',
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
        'ignoreErrors' => [
            // Le déplacement et les magasins ouvrent leurs connexions avec les paramètres de la connexion gérée, que seule
            // Connection::getParams() rend : DoctrineBundle et DBAL n'ont pas d'autre API publique pour les lire.
            [
                'identifier' => 'method.internal',
                'path' => 'src/Infrastructure/Doctrine/PinnedConnection.php',
                'count' => 1,
            ],
            // Le DSN d'un transport Messenger est lu comme la fabrique Doctrine le lit, avec parse_url() : un autre analyseur
            // pourrait y trouver une autre connexion que celle sur laquelle le transport écrira.
            [
                'identifier' => 'phil.parseUrl',
                'path' => 'src/Infrastructure/Messenger/RefuseTenantConnectionTransport.php',
                'count' => 1,
            ],
            // A fatal error runs neither `finally` nor destructors: without a shutdown function, the migrations of a
            // console that ends that way go on alone, with no timeout and their databases neither suspended nor
            // resumed. It is registered once per process, and each run takes its stop back in its `finally`, so that a
            // worker keeps one shutdown function and nothing of the runs it served. Not reported by every version of
            // the shared configuration.
            [
                'identifier' => 'phil.processState',
                'path' => 'src/Infrastructure/Migration/RunsInProgress.php',
                'count' => 1,
                'reportUnmatched' => false,
            ],
        ],
    ],
];
