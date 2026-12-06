<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    // The package is released from its own repository: its CHANGELOG uses every section.
    'docs' => ['public' => true],
    // Passe taint de Psalm (ronde 104) : les chemins relus, faux positifs nommés un à un.
    'psalm' => [
        'suppress' => [
            // le pays est un code ISO 3166-1 de symfony/intl (Countries::code()), le nom d'une liste sans barre oblique
            // ; le chemin passe par la base, où Psalm confond les tables de tous les paquets.
            'TaintedInclude' => ['src/AddressFormats.php', 'src/Subdivisions.php'],
        ],
    ],
];
