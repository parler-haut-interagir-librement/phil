<?php

declare(strict_types=1);

use Phil\ReportingBundle\Infrastructure\Store\PrivateDirectory;

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // A numeric string and a float subtract alike: the `(float)` of the `U.u` of a moment only tells PHPStan so.
            'CastFloat' => [
                'ignoreSourceCodeByRegex' => ['.*->format\\(\'U\\.u\'\\).*'],
            ],
            // The delay comes from the clock of the machine, a few microseconds more at each call: no test can tell the
            // rounding up of the millisecond from its rounding down.
            'RoundingFamily' => [
                'ignoreSourceCodeByRegex' => ['.*ceil\\(.*microtime\\(true\\).*'],
            ],
            // Casts that only serve PHPStan: a widget without a metric has a series, which the configuration checks; a
            // number formatter and a stream of a few bytes fail only when their extension is broken, where the empty
            // text and `false` read alike.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$widget\\[\'metric\'\\] \\?\\? \\(string\\) \\$widget\\[\'series\'\\],',
                    'return \\[\'direction\' => \\$direction, \'percent\' => \\(string\\) \\$formatter->format\\(.*',
                    'return \\(string\\) stream_get_contents\\(\\$this->handle\\);',
                    // The directory exists once prepared, so realpath() never gives false; a handle just opened is
                    // never closed, so stream_get_contents() never gives false either.
                    '\\$directory = \\(string\\) realpath\\(\\$this->path\\);',
                    '\\$last = \\(string\\) stream_get_contents\\(\\$handle\\);',
                ],
            ],
            // A collator gives false only when ICU itself fails, which no test can provoke: the cast serves PHPStan.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => ['\\$order = \\(int\\) \\$collator->compare\\(.*'],
            ],
            // The streams closed in a `finally`: a stream left open is closed when it is collected, so no test sees the
            // difference, but a worker that runs for days would hold one descriptor per report until then.
            'UnwrapFinally' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$stream->close\\(\\);',
                    '\\$content->close\\(\\);',
                    '\\$target->close\\(\\);',
                    '\\$closed = fclose\\(\\$handle\\);',
                    // The file of a schedule's run: a handle left open is closed, and its lock released, when the
                    // method returns and PHP frees it.
                    '\\$last = \\(string\\) stream_get_contents\\(\\$handle\\);',
                ],
            ],
            // A stream its opener closes as soon as it is done with it — a file just written, the file an export command
            // wrote: a stream left open is closed when it is collected, so no test sees the difference, but a worker
            // that runs for days would hold one descriptor per report until then.
            // The stat cache of PHP goes stale only when another process changes the directory: the functions of PHP
            // that change a file clear it themselves, so no test of one process sees the difference. A long-running
            // worker does.
            // The lock of a schedule's run only shows between two processes: one test process never waits on it.
            'FunctionCallRemoval' => [
                'ignoreSourceCodeByRegex' => ['clearstatcache\\(true, \\$this->path\\);', 'flock\\(\\$handle, \\\\LOCK_EX\\);'],
            ],
            // A write to a regular file just truncated fails only on a full disk, which no test provokes. A fallback of
            // tempnam() outside the directory fails anyway, at the rename into the directory it could not write in,
            // with the same exception, and the `finally` removes it.
            'Throw_' => [
                'ignore' => [PrivateDirectory::class.'::temporary'],
                'ignoreSourceCodeByRegex' => ['.*The run of the schedule "%s" cannot be written to "%s".*'],
            ],
            'LogicalOr' => [
                'ignore' => [PrivateDirectory::class.'::temporary'],
            ],
            'MethodCallRemoval' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$target->close\\(\\);',
                ],
            ],
            // The depth of a job's JSON is a bound against a hostile file, three levels deep when honest: a file one
            // level deeper or shallower than the bound is refused alike, for its shape.
            // The depth of the totals of an activity without a unit: its path is empty, so a slice of any length is empty
            // too.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'return \\[\\[\'\', 0\\]\\];',
                    '\\$job = ReportJob::fromArray\\(json_decode\\(\\$json, true, 16, .*',
                ],
            ],
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'return \\[\\[\'\', 0\\]\\];',
                    '\\$job = ReportJob::fromArray\\(json_decode\\(\\$json, true, 16, .*',
                ],
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
    // Passe taint de Psalm (ronde 104) : les chemins relus, faux positifs nommés un à un.
    'psalm' => [
        'suppress' => [
            // request_host : le chemin passe par la base, où Psalm confond les tables de tous les paquets.
            'TaintedCustom' => ['src/Infrastructure/Delivery/MailDelivery.php'],
        ],
    ],
];
