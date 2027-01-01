<?php

declare(strict_types=1);

use Phil\HttpCacheTagsBundle\Infrastructure\Http\ResponseTagsListener;

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'docs' => ['public' => true, 'words' => ['Fastly', 'nginx', 'xkey']],
    'infection' => [
        'mutators' => [
            'DecrementInteger' => [
                'ignore' => [
                    // ResponseTags::lifetimes() ramène une durée négative à 0.
                    ResponseTagsListener::class.'::gatherFragment',
                ],
            ],
        ],
    ],
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // à corriger : déplacer les attributs dans un espace de noms Attribute (rupture de l’API publique).
            [
                'identifier' => 'symplify.requireAttributeNamespace',
                'path' => 'src/Infrastructure/Http/CacheTag.php',
                'count' => 1,
            ],
            // à corriger : déplacer les exceptions dans un espace de noms Exception (rupture de l’API publique).
            [
                'identifier' => 'symplify.requireExceptionNamespace',
                'path' => 'src/Infrastructure/Purger/PurgeFailed.php',
                'count' => 1,
            ],
            // à corriger : déplacer les interfaces dans un espace de noms Contract (rupture de l’API publique).
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'paths' => [
                    'src/Application/CacheTagPurger.php',
                    'src/Application/CacheTagResolver.php',
                ],
            ],
        ],
    ],
];
