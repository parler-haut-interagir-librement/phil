<?php

declare(strict_types=1);

namespace Phil\LocaleBundle;

use Doctrine\ORM\EntityManagerInterface;
use Override;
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
use Phil\LocaleDimensions\DeclaredLocales;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * The language of each request, from an ordered list of sources — the route, the host, `ui_locales`, the visitor's
 * choice, their account, the browser —, matched to the closest locale the site serves, and a switcher that keeps the page.
 *
 * ```yaml
 * phil_locale:
 *     locales:
 *         fr: { formats: [fr_CA, fr_FR] }
 *         en: { formats: [en_CA, en_US] }
 * ```
 *
 * @phpstan-import-type LocaleConfig from SiteLocales
 *
 * @phpstan-type Config array{default: ?string, locales: array<array-key, LocaleConfig>, sources: list<string>, set_php_locale: bool, account_table: bool, entity_manager: ?string, x_default: array<string, string>, cookie: array{name: string, lifetime_days: int, domain: ?string}}
 */
final class PhilLocaleBundle extends AbstractBundle
{
    /** The tag of the services that translate the parameters of a page's address. */
    public const string ROUTE_PARAMETERS_TAG = 'phil_locale.route_parameters';

    private const array SOURCES = [
        RouteSource::NAME => RouteSource::class,
        HostSource::NAME => HostSource::class,
        UiLocalesSource::NAME => UiLocalesSource::class,
        ChoiceSource::NAME => ChoiceSource::class,
        AccountSource::NAME => AccountSource::class,
        AcceptLanguageSource::NAME => AcceptLanguageSource::class,
    ];

    #[Override]
    protected string $extensionAlias = 'phil_locale';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new EnabledLocalesPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $children
            ->scalarNode('default')
                ->info('The locale of a visitor who asked for none the site serves; the first of the list when null.')
                ->defaultNull()
            ->end()
            ->arrayNode('sources')
                ->info('Where to read the language, in order: "route", "host", "ui_locales", "choice", "account", "accept_language", or the id of a service that implements LocaleSource.')
                // An order written in two files is the last one, not both in a row.
                ->performNoDeepMerging()
                ->scalarPrototype()->cannotBeEmpty()->end()
                ->defaultValue(array_keys(self::SOURCES))
                ->validate()
                    ->ifTrue(static fn (array $sources): bool => \count($sources) !== \count(array_unique(array_filter($sources, is_string(...)))))
                    ->thenInvalid('A source is asked once; %s names one twice.')
                ->end()
            ->end()
            ->booleanNode('set_php_locale')
                ->info("Whether PHP's default locale becomes the one of the dates and numbers, which Twig's intl filters and Symfony's forms read.")
                ->defaultTrue()
            ->end()
            ->booleanNode('account_table')
                ->info("Whether the accounts' languages live in the bundle's table; false for an application that implements AccountLocaleRepository, or keeps none.")
                ->defaultTrue()
            ->end()
            ->scalarNode('entity_manager')
                ->info("The Doctrine entity manager of the bundle's table; the default one when null.")
                ->defaultNull()
            ->end()
            ->arrayNode('x_default')
                ->info('The route of the address without a language, such as the page that asks for one, by the route that has one: { home: start }. Search engines get it as "x-default".')
                ->normalizeKeys(false)
                ->useAttributeAsKey('route')
                ->scalarPrototype()->cannotBeEmpty()->end()
                ->validate()
                    ->ifTrue(static function (array $routes): bool {
                        $neutral = array_filter($routes, is_string(...));

                        return \count($routes) !== \count(array_unique($neutral)) || [] !== array_intersect_key($routes, array_flip($neutral));
                    })
                    ->thenInvalid('The address without a language is a route of its own, for one page; %s is not.')
                ->end()
            ->end();
        $children->arrayNode('locales')
            ->info('The locales the site is translated into, "fr" or "fr_CA", the default one first.')
            ->isRequired()
            ->requiresAtLeastOneElement()
            ->normalizeKeys(false)
            ->useAttributeAsKey('locale')
            ->beforeNormalization()
                ->ifTrue(static fn (mixed $locales): bool => \is_array($locales) && array_is_list($locales) && array_all($locales, static fn (mixed $locale): bool => \is_string($locale)))
                ->then(static fn (array $locales): array => array_fill_keys(array_filter($locales, is_string(...)), []))
            ->end()
            ->arrayPrototype()
                ->children()
                    ->arrayNode('formats')
                        ->info('The locales its dates and numbers may be written in, chosen by the region of the visitor, the usual one first; the locale itself when empty.')
                        ->performNoDeepMerging()
                        ->scalarPrototype()->cannotBeEmpty()->end()
                    ->end()
                    ->variableNode('fallbacks')
                        ->info('The served locales read in turn when a content is missing in this one; null for those CLDR gives.')
                        ->defaultNull()
                        ->validate()
                            ->ifTrue(static fn (mixed $fallbacks): bool => null !== $fallbacks && (!\is_array($fallbacks) || !array_is_list($fallbacks) || !array_all($fallbacks, static fn (mixed $locale): bool => \is_string($locale))))
                            ->thenInvalid('The fallbacks are a list of locales, or null; %s is neither.')
                        ->end()
                    ->end()
                    ->arrayNode('accepts')
                        ->info('Other language tags it answers, such as "pt" for "pt_PT", which then serves Brazil too.')
                        ->scalarPrototype()->cannotBeEmpty()->end()
                    ->end()
                    ->scalarNode('host')
                        ->info('The host that serves it, such as "example.com", when each locale has its own.')
                        ->defaultNull()
                    ->end()
                    ->scalarNode('name')
                        ->info('Its name in the switcher; the language written in itself when null.')
                        ->defaultNull()
                    ->end()
                ->end()
            ->end();
        $children->arrayNode('cookie')
            ->info('The cookie that keeps the language a visitor chose with the switcher.')
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('name')
                    ->defaultValue('phil_locale')
                    ->validate()
                        ->ifTrue(static fn (mixed $name): bool => !\is_string($name) || 1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $name))
                        ->thenInvalid('The cookie has letters, digits, "_" and "-", at most 64 characters; %s does not.')
                    ->end()
                ->end()
                // Browsers keep no cookie longer than 400 days.
                ->integerNode('lifetime_days')->info('How long the choice is kept, in days.')->min(1)->max(400)->defaultValue(365)->end()
                ->scalarNode('domain')->info('The domain that shares the choice with its subdomains; the host alone when null.')->defaultNull()->end()
            ->end();
    }

    /**
     * Registers the table of the accounts' languages with Doctrine, when the application has the ORM.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $isWanted = true;

        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $isWanted = \is_array($config) ? false !== ($config['account_table'] ?? $isWanted) : $isWanted;
        }

        if (!$isWanted || !$this->hasOrm($builder)) {
            return;
        }

        $mappings = ['mappings' => ['PhilLocaleBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\LocaleBundle\Domain\Model',
        ]]];
        $manager = $this->entityManager($builder);
        $container->extension('doctrine', ['orm' => null === $manager ? $mappings : ['entity_managers' => [$manager => $mappings]]]);
    }

    /**
     * The name of the entity manager that maps the table; null when the application names none, as DoctrineBundle then takes
     * the mappings without one and refuses them with one.
     */
    private function entityManager(ContainerBuilder $builder): ?string
    {
        $manager = null;
        $managers = [];
        $default = null;

        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $manager = \is_array($config) ? $config['entity_manager'] ?? $manager : $manager;
        }

        foreach ($builder->getExtensionConfig('doctrine') as $config) {
            $orm = \is_array($config) && \is_array($config['orm'] ?? null) ? $config['orm'] : [];
            $default = $orm['default_entity_manager'] ?? $default;
            $managers = [...$managers, ...\is_array($orm['entity_managers'] ?? null) ? array_keys($orm['entity_managers']) : []];
        }

        $manager ??= [] === $managers ? null : $default ?? $managers[0];

        return \is_string($manager) ? $manager : null;
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        // Read now, so that a locale the configuration gets wrong stops the container from building.
        new SiteLocales($this->withoutEnvironment($config['locales'], $builder), $config['default']);

        $builder->registerForAutoconfiguration(LocalizedRouteParameters::class)->addTag(self::ROUTE_PARAMETERS_TAG);

        $services = $container->services();
        $services->set(SiteLocales::class)->args([$config['locales'], $config['default']])->public();
        $services->set(DeclaredLocales::class)
            ->factory([DeclaredLocales::class, 'fromArray'])
            ->args([array_map(static fn (array $locale): ?array => $locale['fallbacks'] ?? null, $config['locales'])])
            ->public();
        $services->set(AccountPreference::class)
            ->args([service(CurrentAccount::class)->nullOnInvalid(), service(AccountLocaleRepository::class)->nullOnInvalid()]);
        $services->set(ChoiceCookie::class)
            ->args([$config['cookie']['name'], $config['cookie']['lifetime_days'], $config['cookie']['domain']]);
        $services->set(ReturnAddress::class)->args([service(SiteLocales::class)]);
        $services->set(LocaleResolver::class)
            ->args([service(SiteLocales::class), array_map($this->source(...), $config['sources'])])
            ->public();
        $services->set(LocaleLinks::class)
            ->args([service(SiteLocales::class), service('router'), tagged_iterator(self::ROUTE_PARAMETERS_TAG), $config['x_default']])
            ->public();
        $services->set(LocaleListener::class)
            ->args([
                service(LocaleResolver::class),
                service(SiteLocales::class),
                service('request_stack'),
                service('router.request_context')->nullOnInvalid(),
                service('translation.locale_switcher')->nullOnInvalid(),
                $config['set_php_locale'],
            ])
            ->tag('kernel.event_subscriber');
        $services->set(ChooseLocaleController::class)
            ->args([service(SiteLocales::class), service(AccountPreference::class), service(ChoiceCookie::class), service(ReturnAddress::class), service('event_dispatcher'), service('logger')->nullOnInvalid()])
            ->tag('controller.service_arguments')
            ->public();

        $services->set(LocaleExtension::class)
            ->args([service(SiteLocales::class), service(LocaleLinks::class), service('request_stack'), service('router'), service('translator')])
            ->tag('twig.attribute_extension')
            // Its functions are methods of the service, which Twig reaches as a runtime.
            ->tag('twig.runtime');

        $this->integrations($container, $builder, $config['account_table'], $config['entity_manager']);
    }

    /**
     * The services that lean on a bundle the application may not have. An alias of the application goes before those of
     * the two ports.
     */
    private function integrations(ContainerConfigurator $container, ContainerBuilder $builder, bool $hasTable, ?string $manager): void
    {
        $services = $container->services();

        if ($this->hasBundle($builder, 'SecurityBundle')) {
            $services->set(TokenCurrentAccount::class)->args([service('security.untracked_token_storage'), service('security.token_storage')]);
            $services->alias(CurrentAccount::class, TokenCurrentAccount::class);
        }

        if ($hasTable && $this->hasOrm($builder)) {
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->set(DoctrineAccountLocaleRepository::class)->args([service(null === $manager ? 'doctrine.orm.entity_manager' : \sprintf('doctrine.orm.%s_entity_manager', $manager))]);
            $services->alias(AccountLocaleRepository::class, DoctrineAccountLocaleRepository::class)->public();

            if ($this->hasBundle($builder, 'PhilPrivacyBundle')) {
                // The table itself, whatever the application answers the port with.
                $services->set(LocalePrivacy::class)
                    ->args([service(DoctrineAccountLocaleRepository::class)])
                    ->tag('phil_privacy.exporter')
                    ->tag('phil_privacy.eraser');
            }
        }
    }

    /**
     * The locales as they can be checked while the container builds: a host read from an environment variable is known
     * only when the application runs, and is checked then.
     *
     * @param array<array-key, LocaleConfig> $locales
     *
     * @return array<array-key, LocaleConfig>
     */
    private function withoutEnvironment(array $locales, ContainerBuilder $builder): array
    {
        foreach (array_keys($locales) as $position => $locale) {
            $variables = [];
            $builder->resolveEnvPlaceholders($locales[$locale]['host'] ?? null, null, $variables);

            if ([] !== $variables) {
                $locales[$locale]['host'] = \sprintf('host-%d.invalid', $position);
            }
        }

        return $locales;
    }

    private function source(string $source): mixed
    {
        return match (true) {
            HostSource::NAME === $source => inline_service(HostSource::class)->args([service(SiteLocales::class)]),
            ChoiceSource::NAME === $source => inline_service(ChoiceSource::class)->args([service(ChoiceCookie::class)]),
            AccountSource::NAME === $source => inline_service(AccountSource::class)->args([service(AccountPreference::class)]),
            isset(self::SOURCES[$source]) => inline_service(self::SOURCES[$source]),
            default => service($source),
        };
    }

    private function hasOrm(ContainerBuilder $builder): bool
    {
        return $this->hasBundle($builder, 'DoctrineBundle') && interface_exists(EntityManagerInterface::class);
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of whatever
        // application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
