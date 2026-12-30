<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Markup;

use Override;
use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\HtmlPurifier;
use Phil\Markup\MarkupCompiler;
use Phil\Ujo\Html\HtmlRenderer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Gives `MarkupCompiler` and `HtmlPurifier` the adapters of `phil/markup` when nobody else did: `phil/markup-bundle`
 * brings its own, with its formats and its limits, and an application may alias a port to its own service.
 *
 * It asks for the services once every bundle is loaded, not for a bundle by its name, which a bundle of the application
 * may share. The compiler renders with the `HtmlRenderer` of the application, which `phil/highlight-bundle` decorates.
 */
final class MarkupDefaultsPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->has(DefaultCompiler::class)) {
            $container->register(DefaultCompiler::class, DefaultCompiler::class)
                ->setArguments([new Reference(HtmlRenderer::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        }

        if (!$container->has(SanitizerPurifier::class)) {
            $container->register(SanitizerPurifier::class, SanitizerPurifier::class)
                ->setFactory([SanitizerPurifier::class, 'defaultPolicies']);
        }

        foreach ([MarkupCompiler::class => DefaultCompiler::class, HtmlPurifier::class => SanitizerPurifier::class] as $port => $adapter) {
            if (!$container->has($port)) {
                $container->setAlias($port, $adapter);
            }
        }
    }
}
