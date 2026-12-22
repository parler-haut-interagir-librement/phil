<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // Doctrine DBAL and Symfony KeyManagement are installed where the tests run: no test can uninstall them to
            // reach the refusal.
            'LogicalNot' => [
                'ignoreSourceCodeByRegex' => [
                    'if \\(!class_exists\\(Connection::class\\)\\).*',
                    'if \\(!interface_exists\\(DataKeyGeneratorInterface::class\\)\\).*',
                ],
            ],
        ],
    ],
    'docs' => [
        'public' => true,
        // The Accessible Canada standard on service delivery, cited by its number.
        'words' => ['ASC'],
    ],
];
