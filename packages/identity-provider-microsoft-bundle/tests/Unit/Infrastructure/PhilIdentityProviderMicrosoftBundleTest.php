<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSignIn;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Cache\MicrosoftSigningKeys;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\DependencyInjection\MicrosoftServices;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Federation\MicrosoftProvider;
use Phil\IdentityProviderMicrosoftBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\IdentityProviderMicrosoftBundle\PhilIdentityProviderMicrosoftBundle;
use Phil\IdentityProviderMicrosoftBundle\Tests\Fixture\FakeMicrosoft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

#[CoversClass(PhilIdentityProviderMicrosoftBundle::class)]
#[CoversClass(MicrosoftServices::class)]
final class PhilIdentityProviderMicrosoftBundleTest extends TestCase
{
    public function testTheProviderIsBuiltAndTagged(): void
    {
        $container = $this->load([]);
        self::assertSame([MicrosoftProvider::class => [[]]], $container->findTaggedServiceIds('phil_identity_provider.external_provider'));
        self::assertSame([SafeHttpTransport::class => [['method' => 'reset']], 'phil_identity_provider_microsoft.discovery' => [['method' => 'reset']], MicrosoftSigningKeys::class => [['method' => 'reset']]], $container->findTaggedServiceIds('kernel.reset'));

        $container->register('clock', MockClock::class);
        $container->register('cache.app', ArrayAdapter::class);
        $container->getDefinition(MicrosoftProvider::class)->setPublic(true);
        $container->getDefinition(MicrosoftSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(MicrosoftProvider::class, $container->get(MicrosoftProvider::class));
        self::assertEquals(new MicrosoftSettings('an-id'), $container->get(MicrosoftSettings::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load(['tenant' => 'organizations', 'profile' => true, 'prompt' => null, 'attempt_lifetime' => 120, 'clock_skew' => 5, 'cache_pool' => 'my.pool', 'http_client' => 'my.client', 'clock' => 'my.clock']);
        $container->register('my.clock', MockClock::class);
        $container->register('my.pool', ArrayAdapter::class);
        $container->register('my.client', MockHttpClient::class);

        $client = $container->getDefinition(SafeHttpTransport::class)->getArgument(0);
        self::assertInstanceOf(Definition::class, $client);
        self::assertEquals(new Reference('my.client'), $client->getArgument(0));

        $container->getDefinition(MicrosoftProvider::class)->setPublic(true);
        $container->getDefinition(MicrosoftSettings::class)->setPublic(true);
        $container->compile(true);
        self::assertInstanceOf(MicrosoftProvider::class, $container->get(MicrosoftProvider::class));
        self::assertEquals(new MicrosoftSettings('an-id', 'organizations', true, null, 120, 5), $container->get(MicrosoftSettings::class));
    }

    public function testTheSignatureIsCheckedAgainstTheKeysThatNameTheirUseAndTheirIssuer(): void
    {
        $container = $this->load(['cache_pool' => 'my.pool']);
        $verifier = $container->getDefinition(MicrosoftSignIn::class)->getArgument(2);
        self::assertInstanceOf(Definition::class, $verifier);

        self::assertEquals(new Reference(MicrosoftSigningKeys::class), $verifier->getArgument(1));
        self::assertSame([['RS256'], 3600, true], \array_slice($verifier->getArguments(), 3, 3));
        self::assertEquals([new Reference('my.pool')], $container->getDefinition(MicrosoftSigningKeys::class)->getArguments());
    }

    #[DataProvider('endpoints')]
    public function testAnEndpointInTheClearIsRefused(string $endpoint): void
    {
        $document = ['issuer' => FakeMicrosoft::HOST.'{tenantid}/v2.0', 'authorization_endpoint' => 'https://example.com/a', 'token_endpoint' => 'https://example.com/t', 'jwks_uri' => 'https://example.com/k'];
        $microsoft = new FakeMicrosoft();
        $microsoft->answers[FakeMicrosoft::DISCOVERY] = new MockResponse((string) json_encode([$endpoint => 'http://example.com/'] + $document), ['response_headers' => ['content-type: application/json']]);

        $this->expectException(AuthenticationException::class);
        MicrosoftServices::discovery($microsoft->transport(), new ArrayAdapter(), new MicrosoftSettings('an-id'))->getConfiguration();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endpoints(): iterable
    {
        yield 'authorization' => ['authorization_endpoint'];
        yield 'token' => ['token_endpoint'];
        yield 'keys' => ['jwks_uri'];
    }

    #[DataProvider('ranges')]
    public function testANumberStaysInItsRange(string $option, int $least, int $most): void
    {
        self::assertTrue($this->load([$option => $least])->has(MicrosoftProvider::class));
        self::assertTrue($this->load([$option => $most])->has(MicrosoftProvider::class));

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
        yield 'clock_skew' => ['clock_skew', 0, 300];
    }

    public function testDisabledItRegistersNothing(): void
    {
        self::assertFalse($this->load(['enabled' => false])->has(MicrosoftProvider::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir(), 'kernel.project_dir' => __DIR__]));
        $extension = new PhilIdentityProviderMicrosoftBundle()->getContainerExtension();
        self::assertNotNull($extension);
        self::assertSame('phil_identity_provider_microsoft', $extension->getAlias());
        $extension->load([['client_id' => 'an-id', 'client_secret' => 'a secret'] + $config], $container);

        return $container;
    }
}
