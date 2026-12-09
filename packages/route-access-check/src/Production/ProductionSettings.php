<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheck\Production;

/**
 * What the production review reads of the application, as the kernel of the production environment runs it.
 */
final readonly class ProductionSettings
{
    /**
     * @param bool         $debug           the kernel's debug mode, APP_DEBUG
     * @param bool         $profiler        whether the profiler is enabled
     * @param list<string> $trustedProxies  the addresses and ranges of framework.trusted_proxies
     * @param string|null  $publicDirectory the directory the web server serves, searched for source maps; null, none
     */
    public function __construct(
        public bool $debug,
        public bool $profiler,
        public array $trustedProxies = [],
        public ?string $publicDirectory = null,
    ) {
    }
}
