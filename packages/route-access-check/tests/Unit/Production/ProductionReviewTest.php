<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheck\Tests\Unit\Production;

use Phil\RouteAccessCheck\Production\ProductionReview;
use Phil\RouteAccessCheck\Production\ProductionSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(ProductionReview::class)]
#[CoversClass(ProductionSettings::class)]
final class ProductionReviewTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        $this->public = sys_get_temp_dir().'/route-access-check-public-'.bin2hex(random_bytes(6));
        mkdir($this->public);
    }

    protected function tearDown(): void
    {
        /** @var SplFileInfo $entry */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->public, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->public);
    }

    public function testAQuietProductionHasNoWarning(): void
    {
        file_put_contents($this->public.'/app.js', '');
        file_put_contents($this->public.'/map', '');
        mkdir($this->public.'/assets.map');

        $review = new ProductionReview(new ProductionSettings(false, false, ['10.0.0.0/8', 'REMOTE_ADDR', '192.168.1.10'], $this->public));

        self::assertSame([], $review->configurationWarnings($this->routes(['/', '/api/document', '/apidoc', '/_profilers', '/swaggerish/{id}'])));
    }

    public function testTheDebugModeAndTheProfilerAreReported(): void
    {
        $warnings = new ProductionReview(new ProductionSettings(true, true))->configurationWarnings(new RouteCollection());

        self::assertSame([ProductionReview::DEBUG, ProductionReview::PROFILER], $warnings);
    }

    public function testTheProfilerRoutesAreReportedOnce(): void
    {
        $warnings = new ProductionReview(new ProductionSettings(false, false))
            ->configurationWarnings($this->routes(['/_wdt/{token}', '/_profiler', '/_profiler/{token}', '/_profiler/{token}', '/home']));

        self::assertSame([\sprintf(ProductionReview::PROFILER_ROUTES, '/_wdt/{token}, /_profiler, /_profiler/{token}')], $warnings);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function documentationPaths(): iterable
    {
        yield 'the prefix' => ['/api/doc'];
        yield 'an extension' => ['/api/docs.{_format}'];
        yield 'a segment' => ['/swagger/index.html'];
        yield 'a placeholder' => ['/openapi{suffix}'];
        yield 'another case' => ['/API/Doc'];
        yield 'graphiql' => ['/api/graphql/graphiql'];
    }

    #[DataProvider('documentationPaths')]
    public function testAnApiDocumentationIsReported(string $path): void
    {
        $warnings = new ProductionReview(new ProductionSettings(false, false))->configurationWarnings($this->routes([$path]));

        self::assertSame([\sprintf(ProductionReview::API_DOCUMENTATION, $path)], $warnings);
    }

    public function testTheDocumentationPathsCanBeReplaced(): void
    {
        $review = new ProductionReview(new ProductionSettings(false, false), ['/reference']);

        self::assertSame(
            [\sprintf(ProductionReview::API_DOCUMENTATION, '/reference/{page}')],
            $review->configurationWarnings($this->routes(['/api/doc', '/reference/{page}'])),
        );
    }

    public function testATrustedProxyRangeOfEveryAddressIsReported(): void
    {
        $review = new ProductionReview(new ProductionSettings(false, false, ['10.0.0.0/8', ' 0.0.0.0/0 ', '::/0']));

        self::assertSame([\sprintf(ProductionReview::TRUSTED_PROXIES, ' 0.0.0.0/0 , ::/0')], $review->configurationWarnings(new RouteCollection()));
    }

    public function testTheSourceMapsOfThePublicDirectoryAreReported(): void
    {
        mkdir($this->public.'/build/js', recursive: true);

        foreach (['build/js/app.js.map', 'build/app.css.MAP', 'a.map', 'b.map', 'c.map', 'd.map', 'build/js/app.js'] as $file) {
            file_put_contents($this->public.'/'.$file, '');
        }

        $warnings = new ProductionReview(new ProductionSettings(false, false, publicDirectory: $this->public.'/'))->configurationWarnings(new RouteCollection());

        self::assertSame([\sprintf(ProductionReview::SOURCE_MAPS, 6, 'a.map, b.map, build/app.css.MAP, build/js/app.js.map, c.map and 1 more')], $warnings);
    }

    public function testFiveSourceMapsAreAllNamed(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            file_put_contents($this->public.'/'.$name.'.map', '');
        }

        $warnings = new ProductionReview(new ProductionSettings(false, false, publicDirectory: $this->public))->configurationWarnings(new RouteCollection());

        self::assertSame([\sprintf(ProductionReview::SOURCE_MAPS, 5, 'a.map, b.map, c.map, d.map, e.map')], $warnings);
    }

    public function testTheSearchStopsAtItsBound(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            file_put_contents($this->public.'/'.$name.'.js', '');
        }

        $settings = new ProductionSettings(false, false, publicDirectory: $this->public);

        self::assertSame([\sprintf(ProductionReview::SOURCE_MAP_SCAN_STOPPED, 2)], new ProductionReview($settings, maxScannedEntries: 2)->configurationWarnings(new RouteCollection()));
        self::assertSame([], new ProductionReview($settings, maxScannedEntries: 3)->configurationWarnings(new RouteCollection()));
    }

    public function testAMissingPublicDirectoryIsLeftAside(): void
    {
        $review = new ProductionReview(new ProductionSettings(false, false, publicDirectory: $this->public.'/missing'));

        self::assertSame([], $review->configurationWarnings(new RouteCollection()));
    }

    public function testAnUnreadablePublicDirectoryIsReported(): void
    {
        chmod($this->public, 0o000);

        try {
            if (is_readable($this->public)) {
                self::markTestSkipped('This user reads every directory, as root does.');
            }

            $warnings = new ProductionReview(new ProductionSettings(false, false, publicDirectory: $this->public))->configurationWarnings(new RouteCollection());
        } finally {
            chmod($this->public, 0o700);
        }

        self::assertSame([\sprintf(ProductionReview::UNREADABLE_PUBLIC_DIRECTORY, $this->public)], $warnings);
    }

    /**
     * @param list<string> $paths
     */
    private function routes(array $paths): RouteCollection
    {
        $routes = new RouteCollection();

        foreach ($paths as $index => $path) {
            $routes->add('route_'.$index, new Route($path));
        }

        return $routes;
    }
}
