<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // à corriger : API interne de PHPUnit à remplacer par une API publique.
            [
                'identifier' => 'method.internal',
                'path' => 'tests/Unit/Restore/RestoreGuardTest.php',
                'count' => 1,
            ],
            // à corriger : déplacer les interfaces dans un espace de noms Contract (rupture de l’API publique).
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'paths' => [
                    'src/Database/CommandRunner.php',
                    'src/Database/DatabaseClient.php',
                ],
            ],
            // à corriger : type natif manquant (ressource ou paramètre de fermeture) pour la couverture de types à 100 %.
            [
                'identifier' => 'typeCoverage.paramTypeCoverage',
                // La couverture se calcule sur les fichiers analysés : une analyse des seuls fichiers indexés ne la
                // relève pas toujours.
                'reportUnmatched' => false,
                'paths' => [
                    'src/Encryption/BackupCipher.php',
                    'src/Media/MediaManifest.php',
                    'src/Media/TarReader.php',
                    'src/Media/TarWriter.php',
                ],
            ],
            // à corriger : type natif manquant (ressource ou paramètre de fermeture) pour la couverture de types à 100 %.
            [
                'identifier' => 'typeCoverage.returnTypeCoverage',
                // La couverture se calcule sur les fichiers analysés : une analyse des seuls fichiers indexés ne la
                // relève pas toujours.
                'reportUnmatched' => false,
                'paths' => [
                    'src/Encryption/BackupCipher.php',
                    'src/Media/MediaManifest.php',
                    'tests/Unit/Media/MediaArchiveTest.php',
                ],
            ],
        ],
    ],
    'infection' => [
        'mutators' => [
            // libsodium gives the stream's state and header as two strings: checking the type of one before reading
            // the other gives the same value. fstat() of a stream just opened always answers with its size: the
            // fallback of the media file's size is for static analysis.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '\$state = \\\\is_string\(\$pushed\[0\] \?\? null\) \? \$pushed\[0\] : \'\';',
                    '\$size = fstat\(\$in\)\[\'size\'\] \?\? 0;',
                    '\$length = fstat\(\$stream\)\[\'size\'\] \?\? 0;',
                ],
            ],
            // See `IncrementInteger`. And count_chars() in mode 0 also gives the byte values that do not occur, with a
            // count of zero: they add nothing to the checksum, so mode 0 and mode 1 give the same sum.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    'foreach \(count_chars\(substr_replace\(\$header, \'        \', 148, 8\), 1\) as \$byte => \$count\) \{',
                    '\$header = \\\\is_string\(\$pushed\[1\] \?\? null\) \? \$pushed\[1\] : \'\';',
                    '\$size = fstat\(\$in\)\[\'size\'\] \?\? 0;',
                    '\$length = fstat\(\$stream\)\[\'size\'\] \?\? 0;',
                ],
            ],
            // Four bytes read as hexadecimal never exceed PHP_INT_MAX: hexdec() gives an integer, and the cast only
            // tells its type to static analysis.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => [
                    // ftell() of a file just read gives its position: the cast only tells its type too.
                    'if \(\$entry->size > \$length - \(int\) ftell\(\$stream\)\) \{',
                    '\$size = \(int\) hexdec\(sodium_bin2hex\(\$this->read\(\$in, 4\)\)\);',
                    // filemtime() of a directory just found gives its time: the cast only tells its type too.
                    '\$writer->addDirectory\(\$name, is_dir\(\$directory\) .* \(int\) filemtime\(\$directory\) : 0\);',
                ],
            ],
            // The stat cache of PHP goes stale only when another process changes the directory: the functions of PHP
            // that change a file clear it themselves, so no test of one process sees the difference. A long-running
            // worker does. A plain file's stream writes through without a buffer, and its descriptor is freed with
            // the writer: a test cannot see the archive's stream left open one moment more.
            'FunctionCallRemoval' => [
                'ignoreSourceCodeByRegex' => [
                    'clearstatcache\\(true, \\$this->path\\);',
                    'clearstatcache\\(true, \\$directory\\);',
                    'fclose\\(\\$this->stream\\);',
                    // chmod() just called on the file cleared it.
                    'clearstatcache\\(true, \\$temporary\\);',
                ],
            ],
            // The directory of a target was checked to exist just before and has just been resolved: `realpath()` gives
            // `false` only if it vanished in between, and `tempnam()` then refuses the empty path all the same.
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$real = \\(string\\) realpath\\(\\$directory\\);',
                    // The same for the backup directory, which `create()` has just made or found.
                    '\\$directory = \\(string\\) realpath\\(\\$this->path\\);',
                    '\\$directory = \\(string\\) realpath\\(.*dirname\\(\\$target\\)\\);',
                ],
            ],
            // The paths an archive holds are the keys of these arrays, read with isset() alone: their value is not.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => [
                    '\$seen\[\$key\] = true;',
                    '\$held\[\$base\]\[\$relative\] = true;',
                ],
            ],
            // The media directory itself, when it exists, is its own place by the comparison that follows too; and a
            // directory inside it is confined only once the media directory exists.
            'LogicalAnd' => [
                'ignoreSourceCodeByRegex' => [
                    'if \(\$directory === \$base && !file_exists\(\$base\)\) \{',
                ],
            ],
            // Both directories exist when they are resolved: `realpath()` gives `false` for one only if it vanished in
            // between.
            'LogicalOr' => [
                'ignoreSourceCodeByRegex' => [
                    'if \(false === \$real \|\| false === \$root .*',
                ],
            ],
            // The stream of the target is closed in a `finally` so that a failing writer does not keep it open one
            // moment more: PHP frees a local resource when the method exits, and the temporary file is removed by the
            // outer `finally` either way.
            'UnwrapFinally' => [
                'ignoreSourceCodeByRegex' => [
                    '\\$writer\\(\\$out, \\$target\\);',
                ],
            ],
            // A chunk length past the largest chunk is refused so that nothing that large is read into memory; read,
            // it would fail to authenticate all the same, so what stands for the refusal is not observable.
            'FalseValue' => [
                'ignoreSourceCodeByRegex' => [
                    '\$plain = \$size > self::CHUNK .*',
                ],
            ],
        ],
    ],
    'fuzz' => [
        // The verification of a media archive on tar files nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'media-archive' => 'tests/Fuzz/media-archive.php',
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
