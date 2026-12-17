<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit;

use Phil\Sitemap\UrlProvider;
use Phil\SitemapBundle\Contract\ImageVisibility;
use Phil\SitemapBundle\Infrastructure\Console\DumpSitemapsCommand;
use Phil\SitemapBundle\Infrastructure\DependencyInjection\SitemapServices;
use Phil\SitemapBundle\Infrastructure\Http\RobotsController;
use Phil\SitemapBundle\Infrastructure\Http\SitemapController;
use Phil\SitemapBundle\Infrastructure\Routing\RouteUrlProvider;
use Phil\SitemapBundle\Infrastructure\Sitemaps;
use Phil\SitemapBundle\PhilSitemapBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\Compressor\CompressorInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilSitemapBundle::class)]
#[CoversClass(SitemapServices::class)]
final class PhilSitemapBundleTest extends TestCase
{
    use ClockSensitiveTrait;

    private const int BUILT_AT = 1_790_000_000;

    public function testTheDefaults(): void
    {
        self::mockTime('@'.self::BUILT_AT);
        $container = $this->load([]);

        self::assertSame('phil_sitemap', $this->extension()->getAlias());
        self::assertSame(['service_container', RouteUrlProvider::class, Sitemaps::class, SitemapController::class, RobotsController::class, DumpSitemapsCommand::class], array_keys($container->getDefinitions()));
        self::assertEquals([new Reference('router'), new Reference('clock'), self::BUILT_AT, 'default', ['priority' => null, 'changefreq' => null, 'lastmod' => null], false], $container->getDefinition(RouteUrlProvider::class)->getArguments());
        self::assertSame(self::BUILT_AT, $container->getDefinition(RouteUrlProvider::class)->getArgument(2));
        self::assertSame([[]], $container->getDefinition(RouteUrlProvider::class)->getTag(SitemapServices::PROVIDER_TAG));
        self::assertEquals([new TaggedIteratorArgument(SitemapServices::PROVIDER_TAG), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), new TaggedIteratorArgument(SitemapServices::IMAGE_VISIBILITY_TAG)], $container->getDefinition(Sitemaps::class)->getArguments());
        self::assertSame([[]], $container->getAutoconfiguredInstanceof()[ImageVisibility::class]->getTag('phil_sitemap.image_visibility'));
        self::assertTrue($container->getDefinition(Sitemaps::class)->isPublic());
        self::assertEquals([new Reference(Sitemaps::class), new Reference('router'), 50000, 3600, false, 52_428_800], $container->getDefinition(SitemapController::class)->getArguments());
        self::assertEquals([new Reference('router'), [], 3600], $container->getDefinition(RobotsController::class)->getArguments());
        self::assertTrue($container->getDefinition(RobotsController::class)->isPublic());
        self::assertTrue($container->getDefinition(RobotsController::class)->hasTag('controller.service_arguments'));
        self::assertTrue($container->getDefinition(SitemapController::class)->isPublic());
        self::assertTrue($container->getDefinition(SitemapController::class)->hasTag('controller.service_arguments'));
        self::assertEquals([new Reference(Sitemaps::class), new Reference('router.request_context'), '%kernel.project_dir%/public', 50000, false, null, 52_428_800], $container->getDefinition(DumpSitemapsCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(DumpSitemapsCommand::class)->hasTag('console.command'));
        self::assertFalse($container->getParameter('phil_sitemap.allow_localhost'));
        self::assertSame([['after' => RouteUrlProvider::class]], $container->getAutoconfiguredInstanceof()[UrlProvider::class]->getTag(SitemapServices::PROVIDER_TAG));
        self::assertSame(['phil_sitemap.url_provider', 50000, ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never']], [SitemapServices::PROVIDER_TAG, SitemapServices::MAX_PER_FILE, SitemapServices::CHANGE_FREQUENCIES]);
    }

    public function testEveryOption(): void
    {
        self::mockTime('@'.self::BUILT_AT);
        $container = $this->load([
            'default_section' => 'main',
            'items_by_set' => 1,
            'dump_directory' => '/var/www/public',
            'cache_max_age' => 0,
            'defaults' => ['priority' => 1.0, 'changefreq' => 'daily', 'lastmod' => 'now'],
            'allow_localhost' => true,
            'precompress' => true,
            'bytes_by_set' => 1,
            'robots' => ['groups' => [['user_agents' => ['*', 'Googlebot-Image'], 'disallow' => ['/admin', '*.pdf$']], ['user_agents' => ['GPTBot'], 'allow' => ['/']]]],
        ]);
        self::assertSame([1, 1], [$container->getDefinition(SitemapController::class)->getArgument(5), $container->getDefinition(DumpSitemapsCommand::class)->getArgument(6)]);
        self::assertSame([[['user_agents' => ['*', 'Googlebot-Image'], 'disallow' => ['/admin', '*.pdf$'], 'allow' => []], ['user_agents' => ['GPTBot'], 'allow' => ['/'], 'disallow' => []]], 0], [$container->getDefinition(RobotsController::class)->getArgument(1), $container->getDefinition(RobotsController::class)->getArgument(2)]);
        self::assertSame([['user_agents' => ['*'], 'allow' => ['/été'], 'disallow' => []]], $this->load(['robots' => ['groups' => [['user_agents' => ['*'], 'allow' => ['/été']]]]])->getDefinition(RobotsController::class)->getArgument(1));
        self::assertSame(52_428_800, $this->load(['bytes_by_set' => 52_428_800])->getDefinition(SitemapController::class)->getArgument(5));
        self::assertEquals(new Reference(CompressorInterface::class), $container->getDefinition(DumpSitemapsCommand::class)->getArgument(5));
        self::assertSame([true, true, true], [$container->getParameter('phil_sitemap.allow_localhost'), $container->getDefinition(SitemapController::class)->getArgument(4), $container->getDefinition(DumpSitemapsCommand::class)->getArgument(4)]);
        self::assertSame(0, $container->getDefinition(SitemapController::class)->getArgument(3));
        self::assertSame(['priority' => 0.7, 'lastmod' => '2026-11-01', 'changefreq' => null], $this->load(['defaults' => ['priority' => 0.7, 'lastmod' => '2026-11-01']])->getDefinition(RouteUrlProvider::class)->getArgument(4));

        self::assertEquals([new Reference('router'), new Reference('clock'), self::BUILT_AT, 'main', ['priority' => 1.0, 'changefreq' => 'daily', 'lastmod' => 'now'], true], $container->getDefinition(RouteUrlProvider::class)->getArguments());
        self::assertSame([1, '/var/www/public'], [$container->getDefinition(SitemapController::class)->getArgument(2), $container->getDefinition(DumpSitemapsCommand::class)->getArgument(2)]);
        self::assertSame(1, $container->getDefinition(DumpSitemapsCommand::class)->getArgument(3));
        $defaults = $this->load(['defaults' => ['priority' => 0.0]])->getDefinition(RouteUrlProvider::class)->getArgument(4);
        self::assertSame([['priority' => 0.0, 'changefreq' => null, 'lastmod' => null], 50000], [$defaults, $this->load(['items_by_set' => 50000])->getDefinition(SitemapController::class)->getArgument(2)]);
        self::assertFalse($this->load(['route_options' => false])->hasDefinition(RouteUrlProvider::class));
        self::assertSame(['changefreq' => null, 'priority' => null, 'lastmod' => null], $this->load(['defaults' => ['changefreq' => null]])->getDefinition(RouteUrlProvider::class)->getArgument(4));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'no default section' => [['default_section' => ''], 'default_section'];
        yield 'no file' => [['items_by_set' => 0], 'items_by_set'];
        yield 'too many pages' => [['items_by_set' => 50001], 'items_by_set'];
        yield 'no directory' => [['dump_directory' => ''], 'dump_directory'];
        yield 'a low priority' => [['defaults' => ['priority' => -0.1]], 'priority'];
        yield 'a high priority' => [['defaults' => ['priority' => 1.1]], 'priority'];
        yield 'an unknown changefreq' => [['defaults' => ['changefreq' => 'often']], 'changefreq'];
        yield 'a priority between steps' => [['defaults' => ['priority' => 0.85]], 'A priority is 0.0 to 1.0, in steps of 0.1; 0.85 is not.'];
        yield 'a lastmod that is no date' => [['defaults' => ['lastmod' => 'someday']], 'A lastmod is "now" or a date; "someday" is not.'];
        yield 'a lastmod that is no string' => [['defaults' => ['lastmod' => true]], 'lastmod'];
        yield 'a negative cache age' => [['cache_max_age' => -1], 'cache_max_age'];
        yield 'a section named like a part' => [['default_section' => 'main_1'], '"main_1" is not a section'];
        yield 'a section with capitals' => [['default_section' => 'Main'], '"Main" is not a section'];
        yield 'no byte' => [['bytes_by_set' => 0], 'bytes_by_set'];
        yield 'more bytes than the protocol' => [['bytes_by_set' => 52_428_801], 'bytes_by_set'];
        yield 'a group without user agent' => [['robots' => ['groups' => [['user_agents' => [], 'disallow' => ['/']]]]], 'user_agents'];
        yield 'a user agent with a space' => [['robots' => ['groups' => [['user_agents' => ['Google bot']]]]], 'A user agent is "*" or a product token of letters, hyphens and underscores (RFC 9309); "Google bot" is not.'];
        yield 'a user agent and a line' => [['robots' => ['groups' => [['user_agents' => ["Googlebot\nDisallow: /"]]]]], 'is not.'];
        yield 'a user agent before a line' => [['robots' => ['groups' => [['user_agents' => ["Googlebot\n"]]]]], 'is not.'];
        yield 'a path before a line' => [['robots' => ['groups' => [['user_agents' => ['*'], 'disallow' => ["/a\n"]]]]], 'does not.'];
        yield 'a path that is no UTF-8' => [['robots' => ['groups' => [['user_agents' => ['*'], 'disallow' => ["/\xFF"]]]]], 'does not.'];
        yield 'a user agent as a number' => [['robots' => ['groups' => [['user_agents' => [7]]]]], 'A user agent is'];
        yield 'a path after the root' => [['robots' => ['groups' => [['user_agents' => ['*'], 'disallow' => ['admin']]]]], 'A robots.txt path starts with "/" or "*" and holds no control character; "admin" does not.'];
        yield 'a path and a line' => [['robots' => ['groups' => [['user_agents' => ['*'], 'allow' => ["/a\nSitemap: https://evil.example/s.xml"]]]]], 'does not.'];
        yield 'a path with a delete' => [['robots' => ['groups' => [['user_agents' => ['*'], 'allow' => ["/a\x7F"]]]]], 'does not.'];
        yield 'a path as a number' => [['robots' => ['groups' => [['user_agents' => ['*'], 'allow' => [7]]]]], 'A robots.txt path'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load($config);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilSitemapBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
