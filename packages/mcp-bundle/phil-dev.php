<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => [
        'public' => true,
        'translations' => 'blocking',
        // The protocol's acronym as package names write it, the name of the attack the bundle refuses, the proof key of
        // OAuth (RFC 7636), and the package symfony/security-csrf, named in the French mirrors.
        'words' => ['mcp', 'trifecta', 'PKCE', 'csrf'],
    ],
    'infection' => [
        'mutators' => [
            // The page needs Twig, symfony/security-csrf and symfony/routing, which the monorepo always installs: with
            // one of the three gone, the page is not registered, which no test of the monorepo can reach.
            'LogicalAnd' => ['ignoreSourceCodeByRegex' => ['.*class_exists\\(Environment::class\\) && interface_exists\\(CsrfTokenManagerInterface::class\\).*']],
        ],
    ],
    'twig' => ['paths' => ['templates']],
];
