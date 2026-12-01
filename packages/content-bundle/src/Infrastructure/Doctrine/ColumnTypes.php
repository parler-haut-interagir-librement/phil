<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Doctrine;

use Phil\ContentBundle\Domain\Content\DimensionContentId;
use Phil\ContentBundle\Domain\Draft\WorkingCopyId;
use Phil\ContentBundle\Domain\Routing\RouteId;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\LocaleType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\VersionType;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\DddBundle\Infrastructure\Doctrine\TypedColumnsPass;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;

/**
 * The column types of the bundle's entities, through the passes of `phil/ddd-bundle`: one `IdentifierType` per
 * identifier class, and the typed field mapper that gives a `Locale` or `Version` property its type. The columns
 * then name no type.
 *
 * The bundle runs the pass of the identifiers itself, so that they have their types even when the application leaves
 * PhilDddBundle out; with it, the pass runs twice and registers the same types.
 */
final class ColumnTypes
{
    /**
     * The identifier classes of the bundle's entities, which the application does not scan.
     */
    public const array IDENTIFIERS = [DimensionContentId::class, RouteId::class, WorkingCopyId::class];

    public static function passes(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new IdentifierTypesPass());
        $container->addCompilerPass(new TypedColumnsPass([Locale::class => LocaleType::NAME, Version::class => VersionType::NAME]));
    }

    public static function identifiers(ServicesConfigurator $services): void
    {
        foreach (self::IDENTIFIERS as $identifier) {
            $services->set($identifier)->resourceTag(IdentifierTypesPass::TAG);
        }
    }
}
