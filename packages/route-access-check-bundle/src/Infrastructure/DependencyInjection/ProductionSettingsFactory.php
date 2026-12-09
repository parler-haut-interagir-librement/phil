<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection;

use Phil\RouteAccessCheck\Production\ProductionSettings;

/**
 * Builds the production settings when the command runs, so that a trusted_proxies read from the environment, such as
 * `%env(TRUSTED_PROXIES)%`, is the value the application runs with.
 */
final class ProductionSettingsFactory
{
    /**
     * @param string|list<string> $trustedProxies framework.trusted_proxies: a comma-separated string or a list
     */
    public static function create(bool $debug, bool $profiler, string|array $trustedProxies, ?string $publicDirectory): ProductionSettings
    {
        $proxies = \is_string($trustedProxies) ? explode(',', $trustedProxies) : $trustedProxies;

        return new ProductionSettings($debug, $profiler, array_values(array_filter(array_map(trim(...), $proxies), static fn (string $proxy): bool => '' !== $proxy)), $publicDirectory);
    }
}
