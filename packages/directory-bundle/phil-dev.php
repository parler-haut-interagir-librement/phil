<?php

declare(strict_types=1);

/*
 * What phil/dev-tools reads of this package: its paths and its exceptions to the shared configurations.
 */
return [
    'paths' => ['src', 'tests'],
    'infection' => [
        'mutators' => [
            // The page is brought back to the first by `max(1, …)`: a default of 0 or of 1 reads the same page.
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*public function __construct\\(int\\|string \\$page = 1, .*',
                ],
            ],
        ],
    ],
    'docs' => ['public' => true, 'words' => ['flushe', 'fusionneurs', 'geocoder', 'geocoders', 'géocodeur', 'géocodeurs', 'ipstack', 'larp', 'larps', 'noarchive', 'normaliseurs', 'RGPD']],
    'phpstan' => [
        // La dette de phil/dev-tools v2 : ce que ses règles relèvent et qui reste à corriger.
        'ignoreErrors' => [
            // Sans gestionnaire d'entités, l'extension Doctrine de PHPStan ne passe pas par le mapper de types par
            // propriété : une colonne sans type lui semble une chaîne.
            [
                'identifier' => 'doctrine.columnType',
                'path' => 'src/Domain/Model/Listing.php',
                'count' => 2,
            ],
            [
                'identifier' => 'doctrine.columnType',
                'path' => 'src/Domain/Model/ListingClaim.php',
                'count' => 4,
            ],
            // à corriger : API interne de PHPUnit à remplacer par une API publique.
            [
                'identifier' => 'method.internal',
                'path' => 'tests/Unit/InfrastructureTest.php',
                'count' => 1,
            ],
            // à corriger : déplacer les interfaces dans un espace de noms Contract (rupture de l’API publique).
            [
                'identifier' => 'symplify.requiredInterfaceContractNamespace',
                'paths' => [
                    'src/Application/RelatedLookup.php',
                    'src/Application/UserErasure.php',
                    'src/Domain/Capability/AddressCapable.php',
                    'src/Domain/Capability/ContactCapable.php',
                    'src/Domain/Capability/EditedByCapable.php',
                    'src/Domain/Capability/GenreDataCapable.php',
                    'src/Domain/Capability/LocationCapable.php',
                    'src/Domain/Capability/RelatedCapable.php',
                ],
            ],
        ],
    ],
    'deptrac' => [
        // A listing is a content: its domain uses the capability traits of phil/content-bundle, which carry the slug,
        // the URL and the marked-up body of their own libraries. Its infrastructure keeps the default rules and sees
        // the integration of phil/ddd-bundle as well: the Doctrine type of the listing identifier extends its
        // `IdentifierType`, which sits in that integration.
        'ruleset' => [
            'PhilDirectoryBundleDomain' => ['DefaultAllowed', 'PhilAddress', 'PhilAddressBundleDomain', 'PhilContact', 'PhilContactBundleDomain', 'PhilContentBundleDomain', 'PhilDdd', 'PhilGeo', 'PhilGeoBundleDomain', 'PhilIndexingConsent', 'PhilLocaleDimensions', 'PhilSitemap', 'PhilSlug', 'PhilUrl', 'PhilMarkup'],
            'PhilDirectoryBundleInfrastructure' => [
                'PhilDirectoryBundleDomain',
                'PhilDirectoryBundleApplication',
                'DefaultAllowed',
                'Forbidden',
                'PhilAddress',
                'PhilAddressBundleDomain',
                'PhilAddressBundleApplication',
                'PhilAddressBundleInfrastructure',
                'PhilAddressBundle',
                'PhilContact',
                'PhilContactBundleDomain',
                'PhilContactBundleApplication',
                'PhilContactBundleInfrastructure',
                'PhilContactBundle',
                'PhilContentBundleDomain',
                'PhilContentBundleApplication',
                'PhilContentBundleInfrastructure',
                'PhilContentBundle',
                'PhilCustomFields',
                'PhilCustomFieldsBundleDomain',
                'PhilCustomFieldsBundleApplication',
                'PhilCustomFieldsBundleInfrastructure',
                'PhilDdd',
                'PhilDddBundleApplication',
                'PhilDddBundleInfrastructure',
                'PhilDddBundleIntegration',
                'PhilDddBundle',
                'PhilGeo',
                'PhilGeoGeocodingAdapter',
                'PhilGeoBundleDomain',
                'PhilGeoBundleApplication',
                'PhilGeoBundleInfrastructure',
                'PhilGeoBundle',
                'PhilIndexingConsent',
                'PhilLocaleDimensions',
                'PhilModerationBundleDomain',
                'PhilModerationBundleApplication',
                'PhilMoney',
                'PhilMoneyBundleApplication',
                'PhilMoneyBundleInfrastructure',
                'PhilOpeningHours',
                'PhilOpeningHoursBundleInfrastructure',
                'PhilPrivacyBundleDomain',
                'PhilPrivacyBundleApplication',
                'PhilResource',
                'PhilSearchBundleDomain',
                'PhilSearchBundleApplication',
                'PhilSitemap',
                'PhilTaxonomyBundleDomain',
                'PhilTaxonomyBundleApplication',
            ],
        ],
    ],
];
