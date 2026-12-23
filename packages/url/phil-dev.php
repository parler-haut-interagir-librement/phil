<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        'ruleset' => [
            // Uri\WhatWg\Url, of PHP's URI extension, reads the address; Deptrac counts it among the foreign classes.
            'PhilUrl' => ['DefaultAllowed', 'Forbidden', 'PhilEnums', 'PhilEnumsPhpstan'],
        ],
    ],
    'fuzz' => [
        // The readers of a Url, of the declared service hosts and of a ServiceUrl and its references, on addresses
        // nobody wrote, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'url-service-addresses' => 'tests/Fuzz/url-service-addresses.php',
            // The address a message shows, by its origin alone, on any text.
            'url-shown-addresses' => 'tests/Fuzz/url-shown-addresses.php',
            // Where a form redirects, on any target, and the address cleaned of its tracking.
            'url-trusted-redirects' => 'tests/Fuzz/url-trusted-redirects.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // The hosts are looked up with isset(): a value of false is as present as a value of true.
            'TrueValue' => [
                'ignoreSourceCodeByRegex' => ['\\$normalised\\[\\$this->normalise\\(\\$host\\)\\] = true;'],
            ],
            // The written host has no slash, and a special scheme reads `http:///host` as `http://host`: the host is the
            // same with or without the slash after it or before it.
            'Concat' => [
                'ignoreSourceCodeByRegex' => ['\\$ascii = WhatWgUrl::parse\\(.http://.\\.\\$written\\..\\/.\\)\\?->getAsciiHost\\(\\);'],
            ],
            'ConcatOperandRemoval' => [
                'ignoreSourceCodeByRegex' => ['\\$ascii = WhatWgUrl::parse\\(.http://.\\.\\$written\\..\\/.\\)\\?->getAsciiHost\\(\\);'],
            ],
            'CastString' => [
                'ignoreSourceCodeByRegex' => [
                    // An address read by AddressReader is http or https with a host after the slashes: its ASCII host
                    // is never null.
                    '\\$host = \\(string\\) \\$parsed->getAsciiHost\\(\\);',
                    // The pattern of the control characters ShownAddress leaves out has no u modifier and a possessive
                    // quantifier: preg_replace() never fails on it nor gives null, so the cast changes nothing.
                    '\\$address = \\(string\\) preg_replace\\(.*',
                ],
            ],
            // The fast path of a plain ASCII host only skips idn_to_ascii(): the pattern of a host name checks the name
            // after it either way, so a name the fast path lets through or leaves to IDNA comes out the same; only the
            // rule of hyphens in third and fourth place, which the tests hold, tells the two apart.
            'MatchArmRemoval' => [
                'ignoreSourceCodeByRegex' => ['1 === preg_match\\(.\\/\\^\\[a-z0-9\\.-\\]\\+\\$\\/.*=> \\$name,'],
            ],
            'PregMatchRemoveCaret' => [
                'ignoreSourceCodeByRegex' => ['1 === preg_match\\(.\\/\\^\\[a-z0-9\\.-\\]\\+\\$\\/.*=> \\$name,'],
            ],
            'PregMatchRemoveDollar' => [
                'ignoreSourceCodeByRegex' => ['1 === preg_match\\(.\\/\\^\\[a-z0-9\\.-\\]\\+\\$\\/.*=> \\$name,'],
            ],
            // The host read by AddressReader is ASCII and lowercase already, so IDNA only changes a name that the pattern
            // of a host name refuses afterwards: whichever way the fast path goes, the name comes out the same or is refused.
            'Identical' => [
                'ignoreSourceCodeByRegex' => ['1 === preg_match\\(.\\/\\^\\[a-z0-9\\.-\\]\\+\\$\\/.*=> \\$name,'],
            ],
            'LogicalAndAllSubExprNegation' => [
                'ignoreSourceCodeByRegex' => ['1 === preg_match\\(.\\/\\^\\[a-z0-9\\.-\\]\\+\\$\\/.*=> \\$name,'],
            ],
            // The fast path of a rule in ASCII only skips idn_to_ascii(), which gives such a rule back as it is or refuses
            // it, and a rule refused stays as written: the rule comes out the same, only later.
            'ReturnRemoval' => [
                'ignoreSourceCodeByRegex' => ['return \\$rule;'],
            ],
            // A directory or a file that cannot be read gives false or an empty text to file_get_contents(), and the list
            // without rules is refused either way: reading it anyway only adds a PHP warning.
            'LogicalAnd' => [
                'ignoreSourceCodeByRegex' => ['\\$list = is_file\\(\\$path\\) && is_readable\\(\\$path\\) \\? file_get_contents\\(\\$path\\) : false;'],
            ],
            // A Url refuses every whitespace in its text, so the path of a Vimeo address never ends with a new line: the
            // pattern of its path matches the same with or without the D modifier.
            'PregMatchRemoveFlags' => [
                'ignoreSourceCodeByRegex' => [
                    'if \\(KnownUrlType::Vimeo->accepts\\(\\$url\\) && 1 === preg_match\\(.*, \\$url->path, \\$match\\)\\) \\{',
                ],
            ],
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // à corriger : déplacer les interfaces dans un espace de noms Contract (rupture de l’API publique).
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'path' => 'src/UrlType.php',
                'count' => 1,
            ],
        ],
    ],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
];
