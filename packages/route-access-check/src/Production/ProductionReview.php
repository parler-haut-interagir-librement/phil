<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheck\Production;

use FilesystemIterator;
use Override;
use Phil\RouteAccessCheck\Contract\RouteCollectionReview;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Routing\RouteCollection;
use UnexpectedValueException;

/**
 * Reviews what a production deployment exposes beyond its routes' access rules: the debug mode, the profiler and its
 * routes, the source maps of the public directory, the routes of an API documentation, and a trusted_proxies range that
 * lets any client forge X-Forwarded-For. The last entry of access_control is the security configuration's review.
 *
 * Meant for the production environment only: in dev, the debug mode and the profiler are expected.
 */
final readonly class ProductionReview implements RouteCollectionReview
{
    public const string DEBUG = 'The debug mode is on (APP_DEBUG): an error page shows the stack trace, the configuration and the environment. Set APP_DEBUG=0 in production.';

    public const string PROFILER = 'The profiler is enabled: each request it collects is kept with its headers, session and queries. Enable it only in dev, or with framework.profiler.only_exceptions behind a firewall.';

    public const string PROFILER_ROUTES = 'The profiler routes are loaded (%s): anyone who reaches them reads the collected requests. Import config/routes/web_profiler.yaml in dev only.';

    public const string SOURCE_MAPS = 'The public directory serves %d source maps (%s): they give back the original front-end code, comments included. Build the assets without them for production.';

    public const string SOURCE_MAP_SCAN_STOPPED = 'The search for source maps stopped after %d entries of the public directory: the ones beyond were not read.';

    public const string UNREADABLE_PUBLIC_DIRECTORY = 'The public directory %s cannot be read: its source maps were not searched.';

    public const string API_DOCUMENTATION = 'An API documentation is routed (%s): it maps every endpoint and payload for a scraper. Load it in dev only, or protect it.';

    public const string TRUSTED_PROXIES = 'framework.trusted_proxies trusts every address (%s): any client sets its own X-Forwarded-For, and the rate limits and logs see a forged address. List the addresses of your proxies.';

    /** @var list<string> the path prefixes of the profiler and its toolbar */
    public const array PROFILER_PATHS = ['/_profiler', '/_wdt'];

    /** @var list<string> the usual paths of NelmioApiDocBundle, API Platform, Swagger UI, Redoc and GraphiQL */
    public const array API_DOCUMENTATION_PATHS = ['/api/doc', '/api/docs', '/swagger', '/openapi', '/redoc', '/graphiql', '/api/graphql/graphiql'];

    /** Enough for a public directory of built assets, and a bound on the time a misplaced directory costs. */
    public const int MAX_SCANNED_ENTRIES = 100_000;

    /** The source maps a warning names; it counts the others. */
    public const int LISTED_SOURCE_MAPS = 5;

    /**
     * @param list<string> $apiDocumentationPaths the path prefixes of an API documentation, each matched up to a `/`,
     *                                            a `.` or a placeholder
     */
    public function __construct(
        private ProductionSettings $settings,
        private array $apiDocumentationPaths = self::API_DOCUMENTATION_PATHS,
        private int $maxScannedEntries = self::MAX_SCANNED_ENTRIES,
    ) {
    }

    #[Override]
    public function configurationWarnings(RouteCollection $routes): array
    {
        $warnings = [];

        if ($this->settings->debug) {
            $warnings[] = self::DEBUG;
        }

        if ($this->settings->profiler) {
            $warnings[] = self::PROFILER;
        }

        $profilerRoutes = $this->routedPaths($routes, self::PROFILER_PATHS);

        if ([] !== $profilerRoutes) {
            $warnings[] = \sprintf(self::PROFILER_ROUTES, implode(', ', $profilerRoutes));
        }

        $documentation = $this->routedPaths($routes, $this->apiDocumentationPaths);

        if ([] !== $documentation) {
            $warnings[] = \sprintf(self::API_DOCUMENTATION, implode(', ', $documentation));
        }

        $catchAll = array_values(array_filter($this->settings->trustedProxies, $this->trustsEveryAddress(...)));

        if ([] !== $catchAll) {
            $warnings[] = \sprintf(self::TRUSTED_PROXIES, implode(', ', $catchAll));
        }

        return [...$warnings, ...$this->sourceMapWarnings()];
    }

    /**
     * @param list<string> $prefixes
     *
     * @return list<string> the paths of the routes under one of the prefixes, each once
     */
    private function routedPaths(RouteCollection $routes, array $prefixes): array
    {
        $paths = [];

        foreach ($routes->all() as $route) {
            $path = $route->getPath();

            if (array_any($prefixes, static fn (string $prefix): bool => self::isUnder(strtolower($path), strtolower($prefix)))) {
                $paths[$path] = $path;
            }
        }

        return array_values($paths);
    }

    /**
     * Whether the path is the prefix or continues it with a segment, an extension or a placeholder, so that `/api/doc`
     * names `/api/doc.json` and not `/api/document`.
     */
    private static function isUnder(string $path, string $prefix): bool
    {
        return $path === $prefix || (str_starts_with($path, $prefix) && \in_array($path[\strlen($prefix)], ['/', '.', '{'], true));
    }

    /**
     * A range whose prefix length is 0, such as 0.0.0.0/0 or ::/0, holds every address.
     */
    private function trustsEveryAddress(string $proxy): bool
    {
        return str_ends_with(trim($proxy), '/0');
    }

    /**
     * @return list<string>
     */
    private function sourceMapWarnings(): array
    {
        $directory = $this->settings->publicDirectory;

        if (null === $directory || !is_dir($directory)) {
            return [];
        }

        $maps = [];
        $scanned = 0;

        try {
            // Symbolic links are not followed: a link out of the public directory could loop or reach the whole disk.
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

            /** @var SplFileInfo $entry */
            foreach ($entries as $entry) {
                if (++$scanned > $this->maxScannedEntries) {
                    break;
                }

                if ('map' === strtolower($entry->getExtension()) && $entry->isFile()) {
                    $maps[] = ltrim(str_replace('\\', '/', substr($entry->getPathname(), \strlen($directory))), '/');
                }
            }
        } catch (UnexpectedValueException) {
            return [\sprintf(self::UNREADABLE_PUBLIC_DIRECTORY, $directory)];
        }

        $warnings = [];

        if ([] !== $maps) {
            sort($maps);
            $listed = \array_slice($maps, 0, self::LISTED_SOURCE_MAPS);
            $others = \count($maps) - \count($listed);
            $warnings[] = \sprintf(self::SOURCE_MAPS, \count($maps), implode(', ', $listed).($others > 0 ? \sprintf(' and %d more', $others) : ''));
        }

        if ($scanned > $this->maxScannedEntries) {
            $warnings[] = \sprintf(self::SOURCE_MAP_SCAN_STOPPED, $this->maxScannedEntries);
        }

        return $warnings;
    }
}
