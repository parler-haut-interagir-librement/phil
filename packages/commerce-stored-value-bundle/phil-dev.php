<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // à corriger : API dépréciée de Symfony à remplacer.
            [
                'identifier' => 'method.deprecatedInterface',
                'path' => 'tests/Functional/BundleRegistrationTest.php',
                'count' => 1,
            ],
            // à corriger : déplacer les interfaces dans un espace de noms Contract (rupture de l’API publique).
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'paths' => [
                    'src/Application/Port/StoreCreditHolders.php',
                    'src/Domain/Repository/InstrumentRepository.php',
                ],
            ],
        ],
    ],
    // Passe taint de Psalm (ronde 111) : les chemins relus, faux positifs nommés un à un.
    'psalm' => [
        'suppress' => [
            // request_host : le courriel de la carte-cadeau ne porte aucun lien, seulement le code scellé et ce que
            // la commande a reçu ; le chemin passe par la base, où Psalm confond les tables de tous les paquets.
            'TaintedCustom' => ['src/Infrastructure/Mailer/MailerGiftCardCodeSender.php'],
        ],
    ],
];
