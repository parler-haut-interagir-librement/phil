<?php

declare(strict_types=1);

namespace Phil\Rector;

/**
 * The sets to pass to `withSets()`. Each rule names the version of the package it is for, and runs only when the
 * application has that version or a later one: a set stays in `rector.php` from one upgrade to the next.
 */
final class PhilSetList
{
    /**
     * Every package below.
     */
    public const string COMPOSER_BASED = __DIR__.'/../config/sets/composer-based.php';

    /**
     * `phil/commerce-consignment-bundle`.
     */
    public const string COMMERCE_CONSIGNMENT_BUNDLE = __DIR__.'/../config/sets/commerce-consignment-bundle.php';

    /**
     * `phil/data-table-bundle`.
     */
    public const string DATA_TABLE_BUNDLE = __DIR__.'/../config/sets/data-table-bundle.php';

    /**
     * `phil/ddd-bundle`.
     */
    public const string DDD_BUNDLE = __DIR__.'/../config/sets/ddd-bundle.php';

    /**
     * `phil/doctrine-behaviours-bundle`.
     */
    public const string DOCTRINE_BEHAVIOURS_BUNDLE = __DIR__.'/../config/sets/doctrine-behaviours-bundle.php';

    /**
     * `phil/enums`.
     */
    public const string ENUMS = __DIR__.'/../config/sets/enums.php';

    /**
     * `phil/identity-provider-bundle`.
     */
    public const string IDENTITY_PROVIDER_BUNDLE = __DIR__.'/../config/sets/identity-provider-bundle.php';

    /**
     * `phil/paged-media`.
     */
    public const string PAGED_MEDIA = __DIR__.'/../config/sets/paged-media.php';

    /**
     * `tilttek/exchange`.
     */
    public const string TILTTEK_EXCHANGE = __DIR__.'/../config/sets/tilttek-exchange.php';
}
