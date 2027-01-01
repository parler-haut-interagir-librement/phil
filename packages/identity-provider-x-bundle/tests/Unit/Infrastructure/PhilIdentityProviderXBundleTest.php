<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderXBundle\Application\Contract\XApi;
use Phil\IdentityProviderXBundle\Application\XSettings;
use Phil\IdentityProviderXBundle\Infrastructure\DependencyInjection\XServices;
use Phil\IdentityProviderXBundle\Infrastructure\Federation\XProvider;
use Phil\IdentityProviderXBundle\PhilIdentityProviderXBundle;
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

#[CoversClass(PhilIdentityProviderXBundle::class)]
#[CoversClass(XServices::class)]
final class PhilIdentityProviderXBundleTest extends TestCase
{
    public function testTheProviderIsBuiltAndTagged(): void
    {
        $container = $this->load([]);
        self::assertSame([XProvider::class => [[]]], $container->findTaggedServiceIds('phil_identity_provider.external_provider'));
        self::assertSame([XApi::class => [['method' => 'reset']]], $container->findTaggedServiceIds('kernel.reset'));

        $container->register('clock', MockClock::class);
        $container->getDefinition(XProvider::class)->setPublic(true);
        $container->getDefinition(XSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(XProvider::class, $container->get(XProvider::class));
        self::assertEquals(new XSettings('an-id'), $container->get(XSettings::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load(['profile' => true, 'attempt_lifetime' => 120, 'http_client' => 'my.client', 'clock' => 'my.clock']);
        $container->register('my.clock', MockClock::class);
        $container->register('my.client', MockHttpClient::class);

        $client = $container->getDefinition(XApi::class)->getArgument(0);
        self::assertInstanceOf(Definition::class, $client);
        self::assertEquals(new Reference('my.client'), $client->getArgument(0));

        $container->getDefinition(XProvider::class)->setPublic(true);
        $container->getDefinition(XSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(XProvider::class, $container->get(XProvider::class));
        self::assertEquals(new XSettings('an-id', true, 120), $container->get(XSettings::class));
    }

    #[DataProvider('ranges')]
    public function testANumberStaysInItsRange(string $option, int $least, int $most): void
    {
        self::assertTrue($this->load([$option => $least])->has(XProvider::class));
        self::assertTrue($this->load([$option => $most])->has(XProvider::class));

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
        self::assertFalse($this->load(['enabled' => false])->has(XProvider::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir(), 'kernel.project_dir' => __DIR__]));
        $extension = new PhilIdentityProviderXBundle()->getContainerExtension();
        self::assertNotNull($extension);
        self::assertSame('phil_identity_provider_x', $extension->getAlias());
        $extension->load([['client_id' => 'an-id', 'client_secret' => 'a secret'] + $config], $container);

        return $container;
    }
}
