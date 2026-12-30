<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Markup;

use Phil\ContentBundle\Application\Contract\ConversionLosses;
use Phil\ContentBundle\Application\Contract\RawHtmlPermission;
use Phil\ContentBundle\Application\Publication\BodyConverter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The bundle's `BodyConverter` and `ConversionLosses`, aliased to `UjoBodyConverter`, which an application replaces by
 * aliasing the interface to its own service. `MarkupDefaultsPass` gives the ports of `phil/markup` their adapters.
 *
 * With a trusted role, `RawHtmlRole` checks it on Symfony's authorization checker, `security.authorization_checker`,
 * which SecurityBundle registers, and is the `RawHtmlPermission`; `RawHtmlAuthorPass` then wraps it in `AuthorRawHtml`:
 * the body data mapper records on each body whether its author holds it and shows their raw HTML, and the converter
 * publishes the raw HTML of the bodies whose author held it, whoever publishes them.
 */
final class MarkupServices
{
    public static function register(ServicesConfigurator $services, ?string $rawHtmlRole): void
    {
        $services->set(UjoBodyConverter::class)->autowire();

        if (null !== $rawHtmlRole) {
            $services->set(RawHtmlRole::class)
                ->args([service('security.authorization_checker'), $rawHtmlRole]);
            $services->alias(RawHtmlPermission::class, RawHtmlRole::class);
        }

        $services->alias(BodyConverter::class, UjoBodyConverter::class);
        $services->alias(ConversionLosses::class, UjoBodyConverter::class);
    }
}
