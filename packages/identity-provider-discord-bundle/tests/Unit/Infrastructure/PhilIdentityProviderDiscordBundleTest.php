<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderDiscordBundle\Application\Contract\DiscordApi;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSettings;
use Phil\IdentityProviderDiscordBundle\Infrastructure\DependencyInjection\DiscordServices;
use Phil\IdentityProviderDiscordBundle\Infrastructure\Federation\DiscordProvider;
use Phil\IdentityProviderDiscordBundle\PhilIdentityProviderDiscordBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;

#[CoversClass(PhilIdentityProviderDiscordBundle::class)]
#[CoversClass(DiscordServices::class)]
final class PhilIdentityProviderDiscordBundleTest extends TestCase
{
    public function testTheProviderIsBuiltAndTagged(): void
    {
        $container = $this->load([]);
        self::assertSame([DiscordProvider::class => [[]]], $container->findTaggedServiceIds('phil_identity_provider.external_provider'));
        self::assertSame([DiscordApi::class => [['method' => 'reset']]], $container->findTaggedServiceIds('kernel.reset'));

        $container->register('clock', MockClock::class);
        $container->getDefinition(DiscordProvider::class)->setPublic(true);
        $container->getDefinition(DiscordSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(DiscordProvider::class, $container->get(DiscordProvider::class));
        self::assertEquals(new DiscordSettings('an-id'), $container->get(DiscordSettings::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load(['profile' => true, 'attempt_lifetime' => 120, 'http_client' => 'my.client', 'clock' => 'my.clock']);
        $container->register('my.clock', MockClock::class);
        $container->register('my.client', MockHttpClient::class);

        $client = $container->getDefinition(DiscordApi::class)->getArgument(0);
        self::assertInstanceOf(Definition::class, $client);
        self::assertEquals(new Reference('my.client'), $client->getArgument(0));

        $container->getDefinition(DiscordProvider::class)->setPublic(true);
        $container->getDefinition(DiscordSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(DiscordProvider::class, $container->get(DiscordProvider::class));
        self::assertEquals(new DiscordSettings('an-id', true, 120), $container->get(DiscordSettings::class));
    }

    #[DataProvider('ranges')]
    public function testANumberStaysInItsRange(string $option, int $least, int $most): void
    {
        self::assertTrue($this->load([$option => $least])->has(DiscordProvider::class));
        self::assertTrue($this->load([$option => $most])->has(DiscordProvider::class));

        foreach ([$least - 1, $most + 1] as $out) {
            try {
                $this->load([$option => $out]);
                self::fail(\sprintf('%d was accepted.', $out));
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString($option, $invalidConfigurationException->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function ranges(): iterable
    {
        yield 'attempt_lifetime' => ['attempt_lifetime', 60, 3600];
    }

    public function testDisabledItRegistersNothing(): void
    {
        self::assertFalse($this->load(['enabled' => false])->has(DiscordProvider::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir(), 'kernel.project_dir' => __DIR__]));
        $extension = new PhilIdentityProviderDiscordBundle()->getContainerExtension();
        self::assertNotNull($extension);
        self::assertSame('phil_identity_provider_discord', $extension->getAlias());
        $extension->load([['client_id' => 'an-id', 'client_secret' => 'a secret'] + $config], $container);

        return $container;
    }
}
