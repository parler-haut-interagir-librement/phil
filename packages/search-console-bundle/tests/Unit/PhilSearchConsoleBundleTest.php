<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit;

use Phil\SearchConsole\Auth\GoogleTokens;
use Phil\SearchConsole\Auth\RefreshToken;
use Phil\SearchConsole\Auth\ServiceAccount;
use Phil\SearchConsole\Auth\StaticAccessToken;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\SearchConsoleClient;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Application\DailyCopy;
use Phil\SearchConsoleBundle\Application\Properties;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\Measure;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use Phil\SearchConsoleBundle\Infrastructure\Console\CopyCommand;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\DbalFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Doctrine\FigureSchemaListener;
use Phil\SearchConsoleBundle\Infrastructure\Memory\InMemoryFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Messenger\CopySearchConsoleHandler;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleMetric;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleSeries;
use Phil\SearchConsoleBundle\Infrastructure\Scheduler\CopyScheduleProvider;
use Phil\SearchConsoleBundle\PhilSearchConsoleBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilSearchConsoleBundle::class)]
final class PhilSearchConsoleBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_search_console.enabled'));
        self::assertTrue($container->hasDefinition(DailyCopy::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_search_console.enabled'));
        self::assertFalse($container->hasDefinition(DailyCopy::class));
        self::assertFalse($container->hasAlias(FigureStoreInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_search_console', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalFigureStore::class, (string) $container->getAlias(FigureStoreInterface::class));
        self::assertTrue($container->getAlias(FigureStoreInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalFigureStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(FigureSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(FigureSchemaListener::class)->getArguments());
        self::assertEquals([new Reference(Properties::class), new Reference(DailyCopy::class)], $container->getDefinition(CopyCommand::class)->getArguments());
        self::assertEquals([new Reference(DailyCopy::class)], $container->getDefinition(CopySearchConsoleHandler::class)->getArguments());
        self::assertEquals([new Reference(Properties::class), new Reference(FigureStoreInterface::class), new Reference('phil_search_console.clock')], $container->getDefinition(DailyCopy::class)->getArguments());
        self::assertNull($container->getDefinition('phil_search_console.http.api')->getArgument(0));
        self::assertSame([SearchConsoleClient::class, 'limits'], $this->definition($container->getDefinition('phil_search_console.http.api')->getArgument(1))->getFactory());
        self::assertSame([GoogleTokens::class, 'limits'], $this->definition($container->getDefinition('phil_search_console.http.tokens')->getArgument(1))->getFactory());
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_search_console.clock')->getFactory());
        self::assertSame([], $container->getDefinition(Properties::class)->getArgument(0));
        self::assertTrue($container->getDefinition(Properties::class)->isPublic());
        self::assertTrue($container->getDefinition(DailyCopy::class)->isPublic());
        self::assertSame([['command' => 'phil:search-console:copy']], $container->getDefinition(CopyCommand::class)->getTag('console.command'));
        self::assertTrue($container->getDefinition(CopySearchConsoleHandler::class)->hasTag('messenger.message_handler'));
        self::assertFalse($container->hasDefinition(CopyScheduleProvider::class));
        self::assertSame([], $container->findTaggedServiceIds(PhilSearchConsoleBundle::METRIC_SOURCE_TAG));
    }

    public function testTheStoreInMemoryAndTheServicesOfTheApplication(): void
    {
        $container = $this->load([['store' => 'memory', 'connection' => 'other', 'http_client' => 'my_http_client', 'clock' => 'my_clock']]);

        self::assertSame(InMemoryFigureStore::class, (string) $container->getAlias(FigureStoreInterface::class));
        self::assertTrue($container->getAlias(FigureStoreInterface::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryFigureStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalFigureStore::class));
        self::assertFalse($container->hasDefinition(FigureSchemaListener::class));
        self::assertEquals(new Reference('my_http_client'), $container->getDefinition('phil_search_console.http.api')->getArgument(0));
        self::assertEquals(new Reference('my_http_client'), $container->getDefinition('phil_search_console.http.tokens')->getArgument(0));
        self::assertSame('my_clock', (string) $container->getAlias('phil_search_console.clock'));
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'search']]);

        self::assertEquals([new Reference('doctrine.dbal.search_connection')], $container->getDefinition(DbalFigureStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'search']], $container->getDefinition(FigureSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testThePropertiesTheirCredentialsTheirScheduleAndTheirWidgets(): void
    {
        $container = $this->load([['properties' => [
            'site' => ['site_url' => 'sc-domain:example.com', 'service_account' => ['key' => '{"type":"service_account"}', 'subject' => 'owner@example.com']],
            'blog' => [
                'site_url' => 'https://example.com/blog/',
                'refresh_token' => ['client_id' => 'client', 'client_secret' => 'secret', 'refresh_token' => 'refresh'],
                'search_types' => ['image', 'news'],
                'dimensions' => ['country'],
                'initial_days' => 90,
                'max_rows' => 10,
                'schedule' => ['every' => '12 hours', 'from' => '00:00 UTC'],
            ],
            'shop' => ['site_url' => 'sc-domain:shop.example', 'token_provider' => 'my_tokens', 'schedule' => false, 'widgets' => false],
        ]]]);

        $settings = $this->settings($container);
        self::assertCount(3, $settings);
        self::assertSame(['site', 'sc-domain:example.com', ['web'], ['query', 'page'], 30, 50_000], $settings[0]->getArguments());
        self::assertSame(['blog', 'https://example.com/blog/', ['image', 'news'], ['country'], 90, 10], $settings[1]->getArguments());
        $locator = $container->getDefinition(Properties::class)->getArgument(1);
        self::assertInstanceOf(ServiceLocatorArgument::class, $locator);
        self::assertEquals(['site' => new Reference('phil_search_console.client.site'), 'blog' => new Reference('phil_search_console.client.blog'), 'shop' => new Reference('phil_search_console.client.shop')], $locator->getValues());

        $site = $container->getDefinition('phil_search_console.client.site');
        self::assertEquals(new Reference('phil_search_console.http.api'), $site->getArgument(0));
        $tokens = $this->definition($site->getArgument(1));
        self::assertSame(GoogleTokens::class, $tokens->getClass());
        self::assertEquals(new Reference('phil_search_console.http.tokens'), $tokens->getArgument(0));
        self::assertEquals(new Reference('phil_search_console.clock'), $tokens->getArgument(2));
        self::assertSame([ServiceAccount::class, 'fromJson'], $this->definition($tokens->getArgument(1))->getFactory());
        self::assertSame(['{"type":"service_account"}', 'owner@example.com'], $this->definition($tokens->getArgument(1))->getArguments());

        $blog = $this->definition($this->definition($container->getDefinition('phil_search_console.client.blog')->getArgument(1))->getArgument(1));
        self::assertSame(RefreshToken::class, $blog->getClass());
        self::assertSame(['client', 'secret', 'refresh'], $blog->getArguments());
        self::assertEquals(new Reference('my_tokens'), $container->getDefinition('phil_search_console.client.shop')->getArgument(1));

        self::assertSame([[
            'site' => ['every' => '1 day', 'from' => '06:00 America/Los_Angeles'],
            'blog' => ['every' => '12 hours', 'from' => '00:00 UTC'],
        ]], $container->getDefinition(CopyScheduleProvider::class)->getArguments());
        self::assertSame([['name' => 'phil_search_console']], $container->getDefinition(CopyScheduleProvider::class)->getTag('scheduler.schedule_provider'));

        self::assertSame([
            'phil_search_console.metric.site.clicks' => [['key' => 'search_console.site.clicks']],
            'phil_search_console.metric.site.impressions' => [['key' => 'search_console.site.impressions']],
            'phil_search_console.metric.site.ctr' => [['key' => 'search_console.site.ctr']],
            'phil_search_console.metric.site.position' => [['key' => 'search_console.site.position']],
            'phil_search_console.metric.blog.clicks' => [['key' => 'search_console.blog.clicks']],
            'phil_search_console.metric.blog.impressions' => [['key' => 'search_console.blog.impressions']],
            'phil_search_console.metric.blog.ctr' => [['key' => 'search_console.blog.ctr']],
            'phil_search_console.metric.blog.position' => [['key' => 'search_console.blog.position']],
        ], $container->findTaggedServiceIds(PhilSearchConsoleBundle::METRIC_SOURCE_TAG));
        self::assertSame(SearchConsoleMetric::class, $container->getDefinition('phil_search_console.metric.site.ctr')->getClass());
        self::assertEquals([new Reference(FigureStoreInterface::class), 'site', SearchType::Web, Measure::Ctr], $container->getDefinition('phil_search_console.metric.site.ctr')->getArguments());
        self::assertEquals([new Reference(FigureStoreInterface::class), 'blog', SearchType::Image, Measure::Clicks], $container->getDefinition('phil_search_console.metric.blog.clicks')->getArguments());
        self::assertSame([
            'phil_search_console.series.site' => [['key' => 'search_console.site']],
            'phil_search_console.series.blog' => [['key' => 'search_console.blog']],
        ], $container->findTaggedServiceIds(PhilSearchConsoleBundle::SERIES_SOURCE_TAG));
        self::assertSame(SearchConsoleSeries::class, $container->getDefinition('phil_search_console.series.blog')->getClass());
        self::assertEquals([new Reference(FigureStoreInterface::class), 'blog', SearchType::Image], $container->getDefinition('phil_search_console.series.blog')->getArguments());
        self::assertSame(SearchType::Web, $container->getDefinition('phil_search_console.series.site')->getArgument(2));
    }

    public function testTheWebSearchIsTheOneTheWidgetsShowWhenItIsCopied(): void
    {
        $container = $this->load([['properties' => ['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 'my_tokens', 'search_types' => ['image', 'web']]]]]);

        self::assertSame(SearchType::Web, $container->getDefinition('phil_search_console.series.site')->getArgument(2));
    }

    public function testTheServicesWork(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        $json = (string) json_encode(['type' => 'service_account', 'client_email' => 'reader@project.iam.gserviceaccount.com', 'private_key' => $pem]);

        $container = $this->load([['store' => 'memory', 'clock' => 'my_clock', 'properties' => [
            'site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 'my_tokens', 'dimensions' => ['device']],
            'keyed' => ['site_url' => 'sc-domain:example.org', 'service_account' => ['key' => $json]],
        ]]]);
        $container->register('my_tokens', StaticAccessToken::class)->setArguments(['ya29.token']);
        $container->register('my_clock', MockClock::class)->setArguments(['2026-12-05 12:00:00 UTC']);
        $container->compile(true);

        $properties = $container->get(Properties::class);
        self::assertInstanceOf(Properties::class, $properties);
        self::assertSame(['site', 'keyed'], $properties->names());
        self::assertSame([Dimension::Device], $properties->settings('site')->dimensions);
        self::assertInstanceOf(SearchConsoleClient::class, $properties->client('site'));
        self::assertInstanceOf(SearchConsoleClient::class, $properties->client('keyed'));

        $store = $container->get(FigureStoreInterface::class);
        self::assertInstanceOf(FigureStoreInterface::class, $store);
        $store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-04', 1, 1, 1.0, 1.0), []);
        $copy = $container->get(DailyCopy::class);
        self::assertInstanceOf(DailyCopy::class, $copy);
        self::assertNull($copy->copy('site')->types[0]->range);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'a name in capitals' => [['Site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't']], 'A property name is 1 to 64 lowercase letters'];
        yield 'no credentials' => [['site' => ['site_url' => 'sc-domain:example.com']], 'A property has one of "service_account" with its key'];
        yield 'two credentials' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'service_account' => ['key' => '{}']]], 'A property has one of'];
        yield 'a refresh token and a provider' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'refresh_token' => ['client_id' => 'a', 'client_secret' => 'b', 'refresh_token' => 'c']]], 'A property has one of'];
        yield 'a refresh token cut short' => [['site' => ['site_url' => 'sc-domain:example.com', 'refresh_token' => ['client_id' => 'a', 'client_secret' => 'b']]], 'A property has one of'];
        yield 'a subject without a key' => [['site' => ['site_url' => 'sc-domain:example.com', 'service_account' => ['subject' => 'a@example.com']]], 'A property has one of'];
        yield 'a site URL that is none' => [['site' => ['site_url' => 'example.com', 'token_provider' => 't']], 'The site URL is "sc-domain:" and a domain'];
        yield 'a site URL that is no text' => [['site' => ['site_url' => 12, 'token_provider' => 't']], 'The site URL is'];
        yield 'no site URL' => [['site' => ['token_provider' => 't']], 'site_url'];
        yield 'no type of search' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'search_types' => []]], 'search_types'];
        yield 'the date as a dimension' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'dimensions' => ['date']]], 'dimensions'];
        yield 'no initial day' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'initial_days' => 0]], 'initial_days'];
        yield 'too many initial days' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'initial_days' => 481]], 'initial_days'];
        yield 'too many rows' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'max_rows' => 1_000_001]], 'max_rows'];
        yield 'no row' => [['site' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'max_rows' => 0]], 'max_rows'];
    }

    /**
     * @param array<string, mixed> $properties
     */
    #[DataProvider('refusedConfigurations')]
    public function testARefusedConfiguration(array $properties, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([['properties' => $properties]]);
    }

    public function testTheLimitsAreTaken(): void
    {
        $container = $this->load([['properties' => ['a' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'initial_days' => 480, 'max_rows' => 1_000_000, 'search_types' => ['discover', 'googleNews', 'video', 'web', 'image', 'news'], 'dimensions' => ['query', 'page', 'country', 'device', 'searchAppearance']]]]]);

        self::assertSame(['a', 'sc-domain:example.com', ['discover', 'googleNews', 'video', 'web', 'image', 'news'], ['query', 'page', 'country', 'device', 'searchAppearance'], 480, 1_000_000], $this->settings($container)[0]->getArguments());
        self::assertCount(1, $this->settings($this->load([['properties' => ['b' => ['site_url' => 'sc-domain:example.com', 'token_provider' => 't', 'initial_days' => 1, 'max_rows' => 1]]]])));
    }

    /**
     * @return list<Definition>
     */
    private function settings(ContainerBuilder $container): array
    {
        $settings = $container->getDefinition(Properties::class)->getArgument(0);
        self::assertIsArray($settings);

        return array_values(array_map($this->definition(...), $settings));
    }

    private function definition(mixed $definition): Definition
    {
        self::assertInstanceOf(Definition::class, $definition);

        return $definition;
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilSearchConsoleBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
