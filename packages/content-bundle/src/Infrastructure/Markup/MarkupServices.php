<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Markup;

use Phil\ContentBundle\Application\Contract\ConversionLosses;
use Phil\ContentBundle\Application\Contract\RawHtmlPermission;
use Phil\ContentBundle\Application\Publication\BodyConverter;
use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\HtmlPurifier;
use Phil\Markup\MarkupCompiler;
use Phil\Ujo\Html\HtmlRenderer;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The three ports of the body: `MarkupCompiler` and `HtmlPurifier` of `phil/markup`, each aliased to the library's
 * adapter, and the bundle's `BodyConverter` and `ConversionLosses`, aliased to `UjoBodyConverter`. An application replaces any of them by
 * aliasing the interface to its own service. With `phil/markup-bundle`, its adapters are the ones: registered again
 * here, they would replace its own, with the formats and the limits it gives them, or not, by the order of the bundles.
 * Without it, the compiler renders with the `HtmlRenderer` of the application, which `phil/highlight-bundle` decorates.
 *
 * With a trusted role, `RawHtmlRole` checks it on Symfony's authorization checker, `security.authorization_checker`,
 * which SecurityBundle registers, and is the `RawHtmlPermission`; `RawHtmlAuthorPass` then wraps it in `AuthorRawHtml`:
 * the body data mapper records on each body whether its author holds it and shows their raw HTML, and the converter
 * publishes the raw HTML of the bodies whose author held it, whoever publishes them.
 */
final class MarkupServices
{
    public static function register(ServicesConfigurator $services, ?string $rawHtmlRole, bool $markupBundle): void
    {
        if (!$markupBundle) {
            $services->set(DefaultCompiler::class)
                ->args([service(HtmlRenderer::class)->nullOnInvalid()]);
            $services->alias(MarkupCompiler::class, DefaultCompiler::class);
            $services->set(SanitizerPurifier::class)
                ->factory([SanitizerPurifier::class, 'defaultPolicies']);
            $services->alias(HtmlPurifier::class, SanitizerPurifier::class);
        }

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
