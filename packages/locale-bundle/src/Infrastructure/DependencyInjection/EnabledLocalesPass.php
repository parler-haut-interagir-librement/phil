<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\DependencyInjection;

use LogicException;
use Override;
use Phil\LocaleBundle\Application\SiteLocales;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Stops the container from building when the site serves a locale `framework.enabled_locales` leaves out: Symfony would
 * drop its translations, and the pages would be shown in another language without a word.
 */
final readonly class EnabledLocalesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $enabled = $container->getParameterBag()->all()['kernel.enabled_locales'] ?? null;

        if (!\is_array($enabled) || [] === $enabled || !$container->hasDefinition(SiteLocales::class)) {
            return;
        }

        $locales = $container->getDefinition(SiteLocales::class)->getArgument(0);
        $missing = array_diff(\is_array($locales) ? array_map(strval(...), array_keys($locales)) : [], array_filter($enabled, is_string(...)));

        if ([] !== $missing) {
            throw new LogicException(\sprintf('phil_locale serves "%s", which "framework.enabled_locales" leaves out: add it there, or empty that list.', implode('", "', $missing)));
        }
    }
}
