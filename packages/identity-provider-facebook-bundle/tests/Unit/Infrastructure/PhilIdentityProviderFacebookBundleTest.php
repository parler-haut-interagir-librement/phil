<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderFacebookBundle\Application\Contract\FacebookApi;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSettings;
use Phil\IdentityProviderFacebookBundle\Infrastructure\DependencyInjection\FacebookServices;
use Phil\IdentityProviderFacebookBundle\Infrastructure\Federation\FacebookProvider;
use Phil\IdentityProviderFacebookBundle\PhilIdentityProviderFacebookBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

#[CoversClass(PhilIdentityProviderFacebookBundle::class)]
#[CoversClass(FacebookServices::class)]
final class PhilIdentityProviderFacebookBundleTest extends TestCase
{
    public function testTheProviderIsBuiltAndTagged(): void
    {
        $container = $this->load([]);
        self::assertSame([FacebookProvider::class => [[]]], $container->findTaggedServiceIds('phil_identity_provider.external_provider'));
        self::assertSame([FacebookApi::class => [['method' => 'reset']]], $container->findTaggedServiceIds('kernel.reset'));

        $container->register('clock', MockClock::class);
        $container->getDefinition(FacebookProvider::class)->setPublic(true);
        $container->getDefinition(FacebookSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(FacebookProvider::class, $container->get(FacebookProvider::class));
        self::assertEquals(new FacebookSettings('an-id'), $container->get(FacebookSettings::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load(['profile' => true, 'attempt_lifetime' => 120, 'clock' => 'my.clock']);
        $container->register('my.clock', MockClock::class);

        self::assertTrue($container->getDefinition(FacebookApi::class)->getArgument(3));

        $container->getDefinition(FacebookProvider::class)->setPublic(true);
        $container->getDefinition(FacebookSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(FacebookProvider::class, $container->get(FacebookProvider::class));
        self::assertEquals(new FacebookSettings('an-id', true, 120), $container->get(FacebookSettings::class));
    }

    #[DataProvider('ranges')]
    public function testANumberStaysInItsRange(string $option, int $least, int $most): void
    {
        self::assertTrue($this->load([$option => $least])->has(FacebookProvider::class));
        self::assertTrue($this->load([$option => $most])->has(FacebookProvider::class));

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

    /**
     * Its addresses hold the secret and the token, which the client of an application would log.
     */
    public function testFacebookIsNeverCalledWithTheClientOfTheApplication(): void
    {
        $client = $this->load([])->getDefinition(FacebookApi::class)->getArgument(0);
        self::assertInstanceOf(Definition::class, $client);
        self::assertNull($client->getArgument(0));

        $this->expectException(InvalidConfigurationException::class);
        $this->load(['http_client' => 'http_client']);
    }

    public function testDisabledItRegistersNothing(): void
    {
        self::assertFalse($this->load(['enabled' => false])->has(FacebookProvider::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir(), 'kernel.project_dir' => __DIR__]));
        $extension = new PhilIdentityProviderFacebookBundle()->getContainerExtension();
        self::assertNotNull($extension);
        self::assertSame('phil_identity_provider_facebook', $extension->getAlias());
        $extension->load([['client_id' => 'an-id', 'client_secret' => 'a secret'] + $config], $container);

        return $container;
    }
}
