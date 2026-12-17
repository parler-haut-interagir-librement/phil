<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the bundle only suggests: the claim links of access-links, the delivery
        // options of commerce-logistics-bundle, the mailer, the messenger, and the services that wire them.
        'integrations' => ['Infrastructure/AccessLinks', 'Infrastructure/Logistics', 'Infrastructure/Mailer', 'Infrastructure/Messenger', 'Infrastructure/DependencyInjection'],
    ],
    'fuzz' => [
        // The filters of the list, read from a query string, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => [
            'catalogue-filter' => 'tests/Fuzz/catalogue-filter.php',
        ],
    ],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
        'ignoreErrors' => [
            // The repositories stay in Domain\Repository, as Arkitect requires of the ports of a domain's models.
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'paths' => ['src/Domain/Repository/CartRepository.php', 'src/Domain/Repository/CheckoutRepository.php'],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
