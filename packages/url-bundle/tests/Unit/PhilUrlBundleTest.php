<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\DoctrineExtension;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Phil\Url\PublicSuffixList;
use Phil\Url\TrackingParameters;
use Phil\Url\TrustedRedirects;
use Phil\UrlBundle\Application\Link\LinkKind;
use Phil\UrlBundle\Application\Link\LinkKinds;
use Phil\UrlBundle\Application\LocaleOrigins;
use Phil\UrlBundle\Infrastructure\Doctrine\UrlColumnType;
use Phil\UrlBundle\Infrastructure\Form\LinkType;
use Phil\UrlBundle\Infrastructure\Form\TypedUrlType;
use Phil\UrlBundle\Infrastructure\Twig\LinkExtension;
use Phil\UrlBundle\Infrastructure\Twig\UrlExtension;
use Phil\UrlBundle\Infrastructure\Validator\UrlOfTypeValidator;
use Phil\UrlBundle\PhilUrlBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Exception\InvalidTypeException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilUrlBundle::class)]
final class PhilUrlBundleTest extends TestCase
{
    public function testTheExtensionAliasIsPhilUrl(): void
    {
        self::assertSame('phil_url', $this->extension()->getAlias());
    }

    public function testTheServicesAreRegistered(): void
    {
        $container = $this->load([]);

        self::assertSame([
            'service_container',
            TrackingParameters::class,
            TrustedRedirects::class,
            LocaleOrigins::class,
            'phil_url.link_kind.url',
            'phil_url.link_kind.email',
            'phil_url.link_kind.phone',
            'phil_url.link_kind.sms',
            LinkKinds::class,
            LinkType::class,
            TypedUrlType::class,
            UrlOfTypeValidator::class,
            UrlExtension::class,
            LinkExtension::class,
        ], array_keys($container->getDefinitions()));
        self::assertTrue($container->getDefinition(LinkType::class)->hasTag('form.type'));
        self::assertTrue($container->getDefinition(LinkExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(LinkExtension::class)->hasTag('twig.runtime'));
        self::assertSame([[], '%phil_url.allow_localhost%'], $container->getDefinition(TrustedRedirects::class)->getArguments());
        self::assertSame([[], '%phil_url.allow_localhost%'], $container->getDefinition(LocaleOrigins::class)->getArguments());
        self::assertSame([], $container->getDefinition(TrackingParameters::class)->getArguments());
        self::assertSame([TrackingParameters::class, 'with'], $container->getDefinition(TrackingParameters::class)->getFactory());
        self::assertSame(['%phil_url.allow_localhost%', null], $container->getDefinition('phil_url.link_kind.url')->getArguments());
        self::assertSame([false], $container->getDefinition('phil_url.link_kind.phone')->getArguments());
        self::assertSame([true], $container->getDefinition('phil_url.link_kind.sms')->getArguments());

        foreach (['url' => 40, 'email' => 30, 'phone' => 20, 'sms' => 10] as $kind => $priority) {
            self::assertSame([['priority' => $priority]], $container->getDefinition('phil_url.link_kind.'.$kind)->getTag(PhilUrlBundle::LINK_KIND_TAG), $kind);
        }
        self::assertArrayHasKey(LinkKind::class, $container->getAutoconfiguredInstanceof());
        self::assertTrue($container->getAutoconfiguredInstanceof()[LinkKind::class]->hasTag(PhilUrlBundle::LINK_KIND_TAG));
        self::assertFalse($container->hasDefinition(PublicSuffixList::class));
        self::assertTrue($container->getDefinition(TypedUrlType::class)->hasTag('form.type'));
        self::assertTrue($container->getDefinition(UrlOfTypeValidator::class)->hasTag('validator.constraint_validator'));
        self::assertTrue($container->getDefinition(UrlExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(UrlExtension::class)->hasTag('twig.runtime'));
    }

    public function testLocalhostIsRefusedUnlessTheConfigurationAllowsIt(): void
    {
        $default = $this->load([]);
        $allowed = $this->load([['allow_localhost' => true]]);

        self::assertFalse($default->getParameter('phil_url.allow_localhost'));
        self::assertTrue($allowed->getParameter('phil_url.allow_localhost'));

        foreach ([UrlOfTypeValidator::class, UrlExtension::class] as $service) {
            self::assertSame(['$allowLocalhost' => '%phil_url.allow_localhost%'], $allowed->getDefinition($service)->getArguments(), $service);
        }

        self::assertSame('%phil_url.allow_localhost%', $allowed->getDefinition(TypedUrlType::class)->getArgument('$allowLocalhost'));
    }

    public function testTheConfigurationReachesItsServices(): void
    {
        $container = $this->load([[
            'trusted_origins' => ['https://shop.example.com'],
            'tracking_parameters' => ['ref'],
            'public_suffix_list' => '%kernel.project_dir%/var/public_suffix_list.dat',
            'locale_origins' => ['fr' => 'https://exemple.ca', 'en' => 'https://example.ca'],
            'link' => ['strip_tracking' => true],
        ]]);

        self::assertSame([['https://shop.example.com'], '%phil_url.allow_localhost%'], $container->getDefinition(TrustedRedirects::class)->getArguments());
        self::assertSame([['fr' => 'https://exemple.ca', 'en' => 'https://example.ca'], '%phil_url.allow_localhost%'], $container->getDefinition(LocaleOrigins::class)->getArguments());
        self::assertSame(['ref'], $container->getDefinition(TrackingParameters::class)->getArguments());
        self::assertSame([PublicSuffixList::class, 'fromFile'], $container->getDefinition(PublicSuffixList::class)->getFactory());
        self::assertSame(['%kernel.project_dir%/var/public_suffix_list.dat'], $container->getDefinition(PublicSuffixList::class)->getArguments());
        self::assertEquals(new Reference(TrackingParameters::class), $container->getDefinition('phil_url.link_kind.url')->getArgument(1));
        self::assertEquals(new Reference(TrackingParameters::class), $container->getDefinition(TypedUrlType::class)->getArgument('$tracking'));
        self::assertEquals(new Reference(LinkKinds::class), $container->getDefinition(LinkType::class)->getArgument(0));
        self::assertEquals(new Reference(LocaleOrigins::class), $container->getDefinition(LinkExtension::class)->getArgument(0));
        self::assertSame('%phil_url.allow_localhost%', $container->getDefinition(LinkExtension::class)->getArgument(1));
        self::assertEquals(new TaggedIteratorArgument(PhilUrlBundle::LINK_KIND_TAG), $container->getDefinition(LinkKinds::class)->getArgument(0));
    }

    public function testTheColumnTypeReadsLocalhostAsTheConfigurationSays(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('phil_url.allow_localhost', true);

        $bundle = new PhilUrlBundle();
        $bundle->setContainer($container);

        try {
            $bundle->boot();
            self::assertSame('http://localhost/', new UrlColumnType()->convertToPHPValue('http://localhost/', new PostgreSQLPlatform())?->toString());
        } finally {
            UrlColumnType::allowLocalhost(false);
        }
    }

    public function testWithoutTheParameterTheColumnTypeRefusesLocalhost(): void
    {
        $type = new UrlColumnType();
        $refused = 0;

        foreach ([new ContainerBuilder(), $this->containerAllowing(false)] as $container) {
            UrlColumnType::allowLocalhost(true);
            $bundle = new PhilUrlBundle();
            $bundle->setContainer($container);
            $bundle->boot();

            try {
                $type->convertToPHPValue('http://localhost/', new PostgreSQLPlatform());
                self::fail('A localhost address was read.');
            } catch (ValueNotConvertible) {
                ++$refused;
            } finally {
                UrlColumnType::allowLocalhost(false);
            }
        }

        self::assertSame(2, $refused);
    }

    public function testTheSwitchGoesBackToItsDefaultWithTheKernel(): void
    {
        $bundle = new PhilUrlBundle();
        $bundle->setContainer($this->containerAllowing(true));
        $bundle->boot();
        $bundle->shutdown();

        $this->expectException(ValueNotConvertible::class);

        new UrlColumnType()->convertToPHPValue('http://localhost/', new PostgreSQLPlatform());
    }

    private function containerAllowing(bool $value): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('phil_url.allow_localhost', $value);

        return $container;
    }

    public function testTheColumnTypeIsPrependedToDoctrine(): void
    {
        self::assertSame([
            ['dbal' => []],
            ['dbal' => ['types' => [UrlColumnType::NAME => UrlColumnType::class]]],
        ], $this->prepend([], [['dbal' => []]])->getExtensionConfig('doctrine'));
    }

    public function testWithoutDoctrineNothingIsPrepended(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        $container->registerExtension($extension);

        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertFalse($container->hasExtension('doctrine'));
    }

    public function testAColumnTypeSetToTrueIsPrependedLikeTheDefault(): void
    {
        self::assertSame([
            ['dbal' => ['types' => [UrlColumnType::NAME => UrlColumnType::class]]],
        ], $this->prepend([['column_type' => true]], [])->getExtensionConfig('doctrine'));
    }

    public function testAColumnTypeSetToFalseIsNeverPrepended(): void
    {
        self::assertSame([['dbal' => []]], $this->prepend([['column_type' => true], ['column_type' => false]], [['dbal' => []]])->getExtensionConfig('doctrine'));
    }

    public function testAColumnTypeSetToNullFollowsWhatIsInstalled(): void
    {
        self::assertCount(1, $this->prepend([['column_type' => false], ['column_type' => null]], [])->getExtensionConfig('doctrine'));
    }

    public function testAColumnTypeRequiredWithoutDoctrineBundleIsRefusedAtBuild(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        $container->registerExtension($extension);
        $container->loadFromExtension('phil_url', ['column_type' => true]);

        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The column type phil_url needs the package "doctrine/doctrine-bundle": run "composer require doctrine/doctrine-bundle" and register DoctrineBundle, or set "phil_url.column_type" to null or false.');

        $extension->prepend($container);
    }

    public function testAnInvalidColumnTypeIsRefusedAtBuild(): void
    {
        $this->expectException(InvalidTypeException::class);

        $this->prepend([['column_type' => 'yes']], []);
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

    /**
     * @param list<array<string, mixed>> $configs
     * @param list<array<string, mixed>> $doctrine
     */
    private function prepend(array $configs, array $doctrine): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new DoctrineExtension());

        foreach ($doctrine as $config) {
            $container->loadFromExtension('doctrine', $config);
        }

        $extension = $this->extension();
        $container->registerExtension($extension);

        foreach ($configs as $config) {
            $container->loadFromExtension('phil_url', $config);
        }

        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilUrlBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }
}
