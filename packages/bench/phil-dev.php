<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        // The tests of the command start a process for each iteration.
        'timeout' => 90,
        // The density has no peak outside of the values: steps before the first or past the last change nothing.
        'mutators' => [
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*range\\(0, self::STEPS - 1\\)\\);']],
            'Minus' => ['ignoreSourceCodeByRegex' => ['.*range\\(0, self::STEPS - 1\\)\\);']],
            // hrtime(true) is an int on every 64-bit PHP: the cast is for the float of a 32-bit one. The count of the
            // queries before is only null without a counter: the cast tells it to PHPStan.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['\\$nanoseconds \\+?= \\(int\\) \\(hrtime\\(true\\) - \\$start\\);', '.*queryCount\\(\\) - \\(int\\) \\$before : null;']],
            // The file was created a few lines above: false, if it cannot be read, is an empty answer.
            'CastString' => ['ignoreSourceCodeByRegex' => ['\\$answer = \\(string\\) file_get_contents\\(\\$answerFile\\);']],
        ],
    ],
    'deptrac' => [
        // Two layers: the benches; and src/PHPUnit, the assertions published for the test cases of a project, which see
        // PHPUnit, a development requirement, and the ClassLoader every Composer project holds, to find its autoloader.
        'layers' => [
            'PhilBench' => '^Phil\\\\Bench\\\\(?!PHPUnit\\\\).*',
            'PhilBenchPHPUnit' => '^Phil\\\\Bench\\\\PHPUnit\\\\.*',
        ],
        'allow' => ['^Composer\\\\Autoload\\\\.*'],
        'ruleset' => [
            'PhilBench' => ['DefaultAllowed'],
            'PhilBenchPHPUnit' => ['PhilBench', 'DefaultAllowed', 'AllowedComposerAutoload', 'Forbidden'],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
