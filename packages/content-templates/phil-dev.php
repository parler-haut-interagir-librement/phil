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
    'infection' => [
        'mutators' => [
            // The root frame of the parser is never closed nor named in a message: its line is never read.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$root = new Frame\\(\'if\', \'\', 0\\);.*']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$root = new Frame\\(\'if\', \'\', 0\\);.*']],
            // The patterns are fixed and valid: preg_replace() never returns null there, the cast only tells PHPStan.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\$escaped = \\(string\\) preg_replace\\(.*']],
        ],
    ],
    'fuzz' => [
        // The parser of the bodies, the reader of UJO bodies and the reader of Markdown sections, on any bytes.
        'targets' => [
            'template-body' => 'tests/Fuzz/template-body.php',
            'ujo-body' => 'tests/Fuzz/ujo-body.php',
            'markdown-sections' => 'tests/Fuzz/markdown-sections.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
