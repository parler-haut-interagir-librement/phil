<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use LogicException;
use Phil\LocaleBundle\Application\AccountPreference;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Phil\LocaleBundle\Application\Contract\LocalizedRouteParameters;
use Phil\LocaleBundle\Application\LocaleLinks;
use Phil\LocaleBundle\Application\LocaleResolver;
use Phil\LocaleBundle\Application\ReturnAddress;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\LocaleBundle\Infrastructure\DependencyInjection\EnabledLocalesPass;
use Phil\LocaleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\LocaleBundle\Infrastructure\Doctrine\DoctrineAccountLocaleRepository;
use Phil\LocaleBundle\Infrastructure\Http\ChoiceCookie;
use Phil\LocaleBundle\Infrastructure\Http\ChooseLocaleController;
use Phil\LocaleBundle\Infrastructure\Http\LocaleListener;
use Phil\LocaleBundle\Infrastructure\Privacy\LocalePrivacy;
use Phil\LocaleBundle\Infrastructure\Security\TokenCurrentAccount;
use Phil\LocaleBundle\Infrastructure\Source\AcceptLanguageSource;
use Phil\LocaleBundle\Infrastructure\Source\AccountSource;
use Phil\LocaleBundle\Infrastructure\Source\ChoiceSource;
use Phil\LocaleBundle\Infrastructure\Source\HostSource;
use Phil\LocaleBundle\Infrastructure\Source\RouteSource;
use Phil\LocaleBundle\Infrastructure\Source\UiLocalesSource;
use Phil\LocaleBundle\Infrastructure\Twig\LocaleExtension;
use Phil\LocaleBundle\PhilLocaleBundle;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\EnvPlaceholderParameterBag;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(EnabledLocalesPass::class)]
#[CoversClass(PhilLocaleBundle::class)]
final class PhilLocaleBundleTest extends TestCase
{
    private const array ALL = ['SecurityBundle', 'DoctrineBundle', 'PhilPrivacyBundle'];

    public function testTheDefaults(): void
    {
        $container = $this->load([['locales' => ['fr', 'en']]]);

        self::assertSame(['fr', 'en'], array_keys((array) $container->getDefinition(SiteLocales::class)->getArgument(0)));
        self::assertNull($container->getDefinition(SiteLocales::class)->getArgument(1));
        self::assertSame(['phil_locale', 365, null], $container->getDefinition(ChoiceCookie::class)->getArguments());
        self::assertSame([RouteSource::class, HostSource::class, UiLocalesSource::class, ChoiceSource::class, AccountSource::class, AcceptLanguageSource::class], $this->sources($container));
        self::assertSame(
            [LocaleResolver::class, SiteLocales::class, 'request_stack', 'router.request_context', 'translation.locale_switcher', true],
            $this->names($container->getDefinition(LocaleListener::class)->getArguments()),
        );
        self::assertContainsOnlyInstancesOf(Definition::class, (array) $container->getDefinition(LocaleResolver::class)->getArgument(1));
        self::assertSame([SiteLocales::class], $this->names($container->getDefinition(ReturnAddress::class)->getArguments()));
        self::assertSame(['kernel.event_subscriber' => [[]]], $container->getDefinition(LocaleListener::class)->getTags());
        self::assertSame([SiteLocales::class, AccountPreference::class, ChoiceCookie::class, ReturnAddress::class, 'event_dispatcher', 'logger'], $this->names($container->getDefinition(ChooseLocaleController::class)->getArguments()));
        self::assertTrue($container->getDefinition(ChooseLocaleController::class)->hasTag('controller.service_arguments'));
        self::assertSame([SiteLocales::class, LocaleLinks::class, 'request_stack', 'router', 'translator'], $this->names($container->getDefinition(LocaleExtension::class)->getArguments()));
        self::assertSame(['twig.attribute_extension' => [[]], 'twig.runtime' => [[]]], $container->getDefinition(LocaleExtension::class)->getTags());

        $links = $container->getDefinition(LocaleLinks::class)->getArguments();
        self::assertSame([SiteLocales::class, 'router', []], $this->names([$links[0], $links[1], $links[3]]));
        self::assertInstanceOf(TaggedIteratorArgument::class, $links[2]);
        self::assertSame('phil_locale.route_parameters', $links[2]->getTag());
        self::assertTrue($container->getAutoconfiguredInstanceof()[LocalizedRouteParameters::class]->hasTag('phil_locale.route_parameters'));

        foreach ([SiteLocales::class, DeclaredLocales::class, LocaleResolver::class, LocaleLinks::class, ChooseLocaleController::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }
    }

    public function testEveryServiceAnApplicationMayLackIsOptional(): void
    {
        $container = $this->load([['locales' => ['fr']]]);
        $optional = [];

        foreach ([LocaleListener::class, ChooseLocaleController::class, AccountPreference::class] as $service) {
            foreach ($container->getDefinition($service)->getArguments() as $argument) {
                if ($argument instanceof Reference && ContainerInterface::NULL_ON_INVALID_REFERENCE === $argument->getInvalidBehavior()) {
                    $optional[] = (string) $argument;
                }
            }
        }

        self::assertSame(['router.request_context', 'translation.locale_switcher', 'logger', CurrentAccount::class, AccountLocaleRepository::class], $optional);
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load([
            ['default' => 'en', 'locales' => ['fr' => ['formats' => ['fr_FR'], 'fallbacks' => ['en']], 'en' => null], 'sources' => ['route', 'choice']],
            ['locales' => ['fr' => ['formats' => ['fr_CA']]], 'sources' => ['app.kiosk', 'route'], 'set_php_locale' => false, 'x_default' => ['home-page' => 'start'], 'cookie' => ['name' => 'lang', 'lifetime_days' => 1, 'domain' => 'example.com']],
        ]);
        $locales = $container->getDefinition(SiteLocales::class)->getArgument(0);
        self::assertIsArray($locales);
        self::assertIsArray($locales['fr']);

        self::assertSame(['fr_CA'], $locales['fr']['formats']);
        self::assertSame('en', $container->getDefinition(SiteLocales::class)->getArgument(1));
        self::assertSame(['app.kiosk', RouteSource::class], $this->sources($container));
        self::assertFalse($container->getDefinition(LocaleListener::class)->getArgument(5));
        self::assertSame(['home-page' => 'start'], $container->getDefinition(LocaleLinks::class)->getArgument(3));
        self::assertSame(['lang', 1, 'example.com'], $container->getDefinition(ChoiceCookie::class)->getArguments());

        $declared = $container->get(DeclaredLocales::class);
        self::assertInstanceOf(DeclaredLocales::class, $declared);
        self::assertSame(['fr', 'en'], array_map(static fn (Locale $locale): string => $locale->value, $declared->chainFor(Locale::fromString('fr'))->locales));
    }

    public function testTheSourcesHaveTheirServices(): void
    {
        $container = $this->load([['locales' => ['fr'], 'sources' => ['host', 'choice', 'account', 'accept_language']]]);
        $sources = $container->getDefinition(LocaleResolver::class)->getArgument(1);
        self::assertIsArray($sources);

        self::assertSame([[SiteLocales::class], [ChoiceCookie::class], [AccountPreference::class], []], array_map(fn (mixed $source): array => $source instanceof Definition ? $this->names($source->getArguments()) : ['none'], $sources));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testAMistakeInTheConfigurationIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config + ['locales' => ['fr', 'en']]]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'no locale' => [['locales' => []], 'should have at least 1 element'];
        yield 'locales that are no list' => [['locales' => 'fr'], 'Expected "array", but got "string"'];
        yield 'names for locales' => [['locales' => ['fr' => 'Français', 'en' => 'English']], 'Expected "array", but got "string"'];
        yield 'a list of both forms' => [['locales' => [['locale' => 'fr'], 'en']], 'Expected "array", but got "string"'];
        yield 'a source twice' => [['sources' => ['route', 'choice', 'route']], 'A source is asked once; ["route","choice","route"] names one twice.'];
        yield 'an empty source' => [['sources' => ['']], 'cannot contain an empty value'];
        yield 'an empty format' => [['locales' => ['fr' => ['formats' => ['']]]], 'cannot contain an empty value'];
        yield 'an empty tag' => [['locales' => ['fr' => ['accepts' => ['']]]], 'cannot contain an empty value'];
        yield 'one fallback' => [['locales' => ['fr' => ['fallbacks' => 'en']]], 'The fallbacks are a list of locales, or null; "en" is neither.'];
        yield 'fallbacks by key' => [['locales' => ['fr' => ['fallbacks' => ['a' => 'en']]]], 'The fallbacks are a list of locales, or null;'];
        yield 'a fallback that is no text' => [['locales' => ['fr' => ['fallbacks' => ['en', 7]]]], 'The fallbacks are a list of locales, or null;'];
        yield 'a long cookie' => [['cookie' => ['name' => str_repeat('a', 65)]], 'at most 64 characters'];
        yield 'a cookie with a space' => [['cookie' => ['name' => 'a b']], 'The cookie has letters, digits, "_" and "-", at most 64 characters; "a b" does not.'];
        yield 'a cookie with an end of line' => [['cookie' => ['name' => "a\n"]], 'The cookie has letters'];
        yield 'a cookie that is a number' => [['cookie' => ['name' => 7]], 'The cookie has letters'];
        yield 'a cookie of no day' => [['cookie' => ['lifetime_days' => 0]], 'Should be greater than or equal to 1'];
        yield 'a cookie of 401 days' => [['cookie' => ['lifetime_days' => 401]], 'Should be less than or equal to 400'];
        yield 'an empty route' => [['x_default' => ['home' => '']], 'cannot contain an empty value'];
        yield 'one address without a language for two' => [['x_default' => ['home' => 'start', 'news' => 'start']], 'The address without a language is a route of its own, for one page; {"home":"start","news":"start"} is not.'];
        yield 'a route for itself' => [['x_default' => ['home' => 'home']], 'The address without a language is a route of its own'];
    }

    public function testTheLimitsAreAccepted(): void
    {
        $container = $this->load([['locales' => ['fr'], 'cookie' => ['name' => str_repeat('a', 64), 'lifetime_days' => 400], 'sources' => []]]);

        self::assertSame([str_repeat('a', 64), 400, null], $container->getDefinition(ChoiceCookie::class)->getArguments());
        self::assertSame([], $this->sources($container));
    }

    public function testALocaleIsNoLanguageTag(): void
    {
        $this->expectExceptionMessageIsOrContains('"fr-CA" is not a locale of the form');
        $this->load([['locales' => ['fr-CA' => []]]]);
    }

    public function testALocaleThatIsWrongStopsTheContainer(): void
    {
        $this->expectExceptionMessageIsOrContains('The default locale "de" is not one the site serves.');
        $this->load([['locales' => ['fr'], 'default' => 'de']]);
    }

    /**
     * A host read from the environment is known only when the application runs.
     */
    public function testAHostMayComeFromTheEnvironment(): void
    {
        $container = $this->load([['locales' => ['fr' => ['host' => '%env(FR_HOST)%'], 'en' => ['host' => '%env(EN_HOST)%']]]]);
        $locales = $container->getDefinition(SiteLocales::class)->getArgument(0);
        self::assertIsArray($locales);
        self::assertIsArray($locales['fr']);
        self::assertSame($container->getParameterBag()->resolveValue('%env(FR_HOST)%'), $locales['fr']['host']);

        $this->expectExceptionMessageIsOrContains('Either every locale has a host of its own, or none has.');
        $this->load([['locales' => ['fr' => ['host' => '%env(FR_HOST)%'], 'en' => []]]]);
    }

    public function testTheAccountsWithEveryBundle(): void
    {
        $container = $this->load([['locales' => ['fr']]], self::ALL);

        self::assertSame(['security.untracked_token_storage', 'security.token_storage'], $this->names($container->getDefinition(TokenCurrentAccount::class)->getArguments()));
        self::assertSame(TokenCurrentAccount::class, (string) $container->getAlias(CurrentAccount::class));
        self::assertSame(DoctrineAccountLocaleRepository::class, (string) $container->getAlias(AccountLocaleRepository::class));
        self::assertTrue($container->getAlias(AccountLocaleRepository::class)->isPublic());
        self::assertSame(['doctrine.orm.entity_manager'], $this->names($container->getDefinition(DoctrineAccountLocaleRepository::class)->getArguments()));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame([DoctrineAccountLocaleRepository::class], $this->names($container->getDefinition(LocalePrivacy::class)->getArguments()));
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $container->getDefinition(LocalePrivacy::class)->getTags());

        $other = $this->load([['locales' => ['fr'], 'entity_manager' => 'members']], self::ALL);
        self::assertSame(['doctrine.orm.members_entity_manager'], $this->names($other->getDefinition(DoctrineAccountLocaleRepository::class)->getArguments()));
    }

    public function testAnApplicationWithoutABundleHasNoneOfItsServices(): void
    {
        $every = [TokenCurrentAccount::class, BinaryKeysListener::class, DoctrineAccountLocaleRepository::class, LocalePrivacy::class];
        $defined = static fn (ContainerBuilder $container): array => array_values(array_filter($every, $container->hasDefinition(...)));

        self::assertSame([], $defined($this->load([['locales' => ['fr']]])));
        self::assertSame([], $defined($this->load([['locales' => ['fr']]], ['PhilPrivacyBundle'])));
        self::assertSame([TokenCurrentAccount::class], $defined($this->load([['locales' => ['fr'], 'account_table' => false]], self::ALL)));
        self::assertSame([BinaryKeysListener::class, DoctrineAccountLocaleRepository::class], $defined($this->load([['locales' => ['fr']]], ['DoctrineBundle'])));

        $bare = new ContainerBuilder();
        $this->extension()->load([['locales' => ['fr']]], $bare);
        self::assertSame([], $defined($bare));
    }

    /**
     * DoctrineBundle refuses mappings beside `entity_managers`: the container of the application would not build.
     *
     * @param list<array<string, mixed>> $configs
     * @param list<array<string, mixed>> $doctrine
     */
    #[DataProvider('managers')]
    public function testTheTableIsMappedInOneEntityManager(array $configs, array $doctrine, ?string $manager): void
    {
        $mappings = ['mappings' => ['PhilLocaleBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => \dirname(__DIR__, 2).'/src/Domain/Model', 'prefix' => 'Phil\LocaleBundle\Domain\Model']]];

        self::assertEquals(['orm' => null === $manager ? $mappings : ['entity_managers' => [$manager => $mappings]]], $this->prepend($configs, $doctrine)[0]);
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, list<array<string, mixed>>, ?string}>
     */
    public static function managers(): iterable
    {
        $two = ['orm' => ['entity_managers' => ['first' => [], 'second' => []]]];

        yield 'one manager' => [[], [], null];
        yield 'one manager, with options' => [[['account_table' => true]], [['dbal' => []], ['orm' => ['auto_mapping' => true]]], null];
        yield 'two managers' => [[], [['dbal' => []], $two, ['orm' => []]], 'first'];
        yield 'two managers, and a default' => [[], [$two, ['orm' => ['default_entity_manager' => 'second']], ['dbal' => []]], 'second'];
        yield 'two managers in two files' => [[], [['orm' => ['entity_managers' => ['members' => []]]], $two], 'members'];
        yield 'the one named' => [[['entity_manager' => 'second'], ['default' => 'fr']], [$two], 'second'];
    }

    public function testNoTableIsMappedWhenNoneIsWanted(): void
    {
        self::assertSame([], $this->prepend([['account_table' => true], ['account_table' => false], []], []));
        self::assertCount(1, $this->prepend([['account_table' => false], ['account_table' => true]], []));
        self::assertSame([], $this->prepend([], [], []));
    }

    /**
     * @param list<string>|null $enabled
     */
    #[DataProvider('enabled')]
    public function testEveryLocaleIsAmongTheEnabledOnes(?array $enabled, ?string $message): void
    {
        $container = $this->load([['locales' => ['fr', 'en', 'es']]]);
        $bundle = new PhilLocaleBundle();
        $bundle->build($container);

        $passes = array_values(array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof EnabledLocalesPass));
        self::assertCount(1, $passes);

        if (null !== $enabled) {
            $container->setParameter('kernel.enabled_locales', $enabled);
        }

        if (null !== $message) {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessageIs($message);
        }

        $passes[0]->process($container);
        self::assertTrue($container->hasDefinition(SiteLocales::class));
    }

    /**
     * @return iterable<string, array{?list<string>, ?string}>
     */
    public static function enabled(): iterable
    {
        yield 'no list' => [null, null];
        yield 'an empty list' => [[], null];
        yield 'all of them' => [['es', 'en', 'fr', 'de'], null];
        yield 'two left out' => [['en'], 'phil_locale serves "fr", "es", which "framework.enabled_locales" leaves out: add it there, or empty that list.'];
    }

    public function testAnApplicationThatDoesNotConfigureTheBundleIsLeftAlone(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.enabled_locales', ['en']);
        new EnabledLocalesPass()->process($container);

        self::assertFalse($container->hasDefinition(SiteLocales::class));
    }

    public function testTheCatalogsHaveTheSameKeys(): void
    {
        $catalogs = array_map(static fn (string $locale): mixed => require \dirname(__DIR__, 2).'/translations/phil_locale.'.$locale.'.php', ['en', 'fr']);
        self::assertIsArray($catalogs[0]);
        self::assertIsArray($catalogs[1]);

        self::assertSame(array_keys($catalogs[0]), array_keys($catalogs[1]));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param list<array<string, mixed>> $doctrine
     * @param list<string>               $bundles
     *
     * @return list<array<array-key, mixed>> what the bundle added to the configuration of DoctrineBundle
     */
    private function prepend(array $configs, array $doctrine, array $bundles = ['DoctrineBundle']): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', array_fill_keys($bundles, 'class'));

        $extensions = [$this->extension(), new DoctrineBundle()->getContainerExtension()];

        foreach ($extensions as $extension) {
            self::assertInstanceOf(ExtensionInterface::class, $extension);
            $container->registerExtension($extension);
        }

        foreach ($configs as $config) {
            $container->loadFromExtension('phil_locale', $config);
        }

        foreach ($doctrine as $config) {
            $container->loadFromExtension('doctrine', $config);
        }

        self::assertInstanceOf(PrependExtensionInterface::class, $extensions[0]);
        $extensions[0]->prepend($container);

        return array_values(array_filter(\array_slice($container->getExtensionConfig('doctrine'), \count($doctrine)), is_array(...)));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param list<string>               $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder(new EnvPlaceholderParameterBag(['kernel.bundles' => array_fill_keys($bundles, 'class')]));
        $configs = $container->getParameterBag()->resolveValue($configs);
        self::assertIsArray($configs);
        $this->extension()->load(array_filter($configs, is_array(...)), $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilLocaleBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        self::assertSame('phil_locale', $extension->getAlias());

        return $extension;
    }

    /**
     * @return list<string> the class or the identifier of each source, in order
     */
    private function sources(ContainerBuilder $container): array
    {
        $sources = $container->getDefinition(LocaleResolver::class)->getArgument(1);
        self::assertIsArray($sources);

        return array_values(array_map(static fn (mixed $source): string => $source instanceof Definition ? (string) $source->getClass() : ($source instanceof Reference ? (string) $source : ''), $sources));
    }

    /**
     * @param array<array-key, mixed> $arguments
     *
     * @return list<mixed> the arguments, with the identifier of each service
     */
    private function names(array $arguments): array
    {
        return array_values(array_map(static fn (mixed $argument): mixed => $argument instanceof Reference ? (string) $argument : $argument, $arguments));
    }
}
