<?php

declare(strict_types=1);

namespace Phil\UrlBundle;

use Doctrine\DBAL\Types\Type;
use Override;
use Phil\Url\PublicSuffixList;
use Phil\Url\TrackingParameters;
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;
use Phil\UrlBundle\Application\Link\EmailLink;
use Phil\UrlBundle\Application\Link\LinkKind;
use Phil\UrlBundle\Application\Link\LinkKinds;
use Phil\UrlBundle\Application\Link\PhoneLink;
use Phil\UrlBundle\Application\Link\WebLink;
use Phil\UrlBundle\Application\LocaleOrigins;
use Phil\UrlBundle\Infrastructure\Doctrine\TypedColumnsPass;
use Phil\UrlBundle\Infrastructure\Doctrine\UrlColumnType;
use Phil\UrlBundle\Infrastructure\Form\LinkType;
use Phil\UrlBundle\Infrastructure\Form\TypedUrlType;
use Phil\UrlBundle\Infrastructure\Twig\LinkExtension;
use Phil\UrlBundle\Infrastructure\Twig\UrlExtension;
use Phil\UrlBundle\Infrastructure\Validator\UrlOfTypeValidator;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Attribute\AsTwigFilter;

/**
 * `phil/url` in a Symfony application: a field that detects the kind of an address among accepted enum sets, the
 * constraint `UrlOfType`, the column type `phil_url`, and addresses in Twig; the field `LinkType`, the trusted origins
 * a form redirects to, the canonical address on the domain of each language, and the public suffixes.
 */
final class PhilUrlBundle extends AbstractBundle
{
    /** The tag of the kinds of link `LinkType` offers; a service implementing `LinkKind` gets it by autoconfiguration. */
    public const string LINK_KIND_TAG = 'phil_url.link_kind';

    #[Override]
    protected string $extensionAlias = 'phil_url';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('allow_localhost')
                    ->info('Whether localhost and the names under .localhost are addresses: true in development and tests only.')
                    ->defaultFalse()
                ->end()
                ->booleanNode('column_type')
                    ->info('Whether the column type phil_url is registered with DoctrineBundle: null registers it when doctrine/dbal and DoctrineBundle are installed, true requires them, false never registers it.')
                    ->defaultNull()
                ->end()
                ->arrayNode('trusted_origins')
                    ->info("The other origins a form may send its visitor to, https://shop.example.com: the site's own pages always are.")
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('tracking_parameters')
                    ->info('The names of tracking parameters the application adds to those of TrackingParameters.')
                    ->scalarPrototype()->end()
                ->end()
                ->scalarNode('public_suffix_list')
                    ->info('The path of the Public Suffix List the application keeps up to date (https://publicsuffix.org/list/public_suffix_list.dat); the service PublicSuffixList exists only with it.')
                    ->defaultNull()
                ->end()
                ->arrayNode('locale_origins')
                    ->info('The origin of each language of a site with a domain per language, fr: https://exemple.ca, for canonical_url.')
                    ->useAttributeAsKey('locale')
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('link')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('strip_tracking')
                            ->info('Whether the field LinkType takes the tracking parameters out of the web addresses it keeps.')
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function boot(): void
    {
        if (!$this->dbalIsInstalled()) {
            return;
        }

        $container = $this->container;
        UrlColumnType::allowLocalhost($container instanceof ContainerInterface && $container->hasParameter('phil_url.allow_localhost') && true === $container->getParameter('phil_url.allow_localhost'));
    }

    /**
     * The column type's switch goes back to its default with the kernel: a kernel booted next, or a test after it, reads
     * its own configuration, never the last one's.
     */
    #[Override]
    public function shutdown(): void
    {
        if (!$this->dbalIsInstalled()) {
            return;
        }

        UrlColumnType::allowLocalhost(false);
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        // A column typed Url names no type. The pass takes the name of the type, not its class, which needs
        // Doctrine DBAL.
        $container->addCompilerPass(new TypedColumnsPass([Url::class => 'phil_url']));
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $wanted = $this->columnTypeSetting($builder);

        if (false === $wanted) {
            return;
        }

        $missing = match (true) {
            !$this->dbalIsInstalled() => 'doctrine/dbal',
            !$builder->hasExtension('doctrine') => 'doctrine/doctrine-bundle',
            default => null,
        };

        if (null !== $missing) {
            if (true === $wanted) {
                throw new InvalidConfigurationException(\sprintf('The column type phil_url needs the package "%s": run "composer require %s" and register DoctrineBundle, or set "phil_url.column_type" to null or false.', $missing, $missing));
            }

            return;
        }

        $container->extension('doctrine', ['dbal' => ['types' => [UrlColumnType::NAME => UrlColumnType::class]]]);
    }

    /**
     * `UrlColumnType` extends a class of `doctrine/dbal`, a package the bundle only suggests: nothing loads it unless
     * that package is installed.
     */
    private function dbalIsInstalled(): bool
    {
        return class_exists(Type::class);
    }

    /**
     * The key `column_type` as the application's configuration sets it, read before the extensions load: DoctrineBundle
     * learns of the column type by a prepended configuration.
     */
    private function columnTypeSetting(ContainerBuilder $builder): ?bool
    {
        $extension = $this->getContainerExtension();
        $configuration = $extension instanceof ConfigurationExtensionInterface ? $extension->getConfiguration([], $builder) : null;

        if (!$configuration instanceof ConfigurationInterface) {
            return null;
        }

        $config = new Processor()->processConfiguration($configuration, $builder->getExtensionConfig($this->extensionAlias));
        $wanted = $config['column_type'] ?? null;

        return \is_bool($wanted) ? $wanted : null;
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()->set('phil_url.allow_localhost', true === $config['allow_localhost']);
        $services = $container->services();
        $services->set(TrackingParameters::class)->factory(TrackingParameters::with(...))->args(\is_array($config['tracking_parameters']) ? $config['tracking_parameters'] : []);
        $services->set(TrustedRedirects::class)->args([$config['trusted_origins'], '%phil_url.allow_localhost%']);
        $services->set(LocaleOrigins::class)->args([$config['locale_origins'], '%phil_url.allow_localhost%']);

        if (\is_string($config['public_suffix_list'])) {
            $services->set(PublicSuffixList::class)->factory([PublicSuffixList::class, 'fromFile'])->args([$config['public_suffix_list']]);
        }

        $builder->registerForAutoconfiguration(LinkKind::class)->addTag(self::LINK_KIND_TAG);
        $services->set('phil_url.link_kind.url', WebLink::class)
            ->args(['%phil_url.allow_localhost%', \is_array($config['link']) && true === $config['link']['strip_tracking'] ? new Reference(TrackingParameters::class) : null])
            ->tag(self::LINK_KIND_TAG, ['priority' => 40]);
        $services->set('phil_url.link_kind.email', EmailLink::class)->tag(self::LINK_KIND_TAG, ['priority' => 30]);
        $services->set('phil_url.link_kind.phone', PhoneLink::class)->args([false])->tag(self::LINK_KIND_TAG, ['priority' => 20]);
        $services->set('phil_url.link_kind.sms', PhoneLink::class)->args([true])->tag(self::LINK_KIND_TAG, ['priority' => 10]);
        $services->set(LinkKinds::class)->args([new TaggedIteratorArgument(self::LINK_KIND_TAG)]);
        $services->set(LinkType::class)->args([new Reference(LinkKinds::class)])->tag('form.type');

        $services->set(TypedUrlType::class)->arg('$allowLocalhost', '%phil_url.allow_localhost%')->arg('$tracking', new Reference(TrackingParameters::class))->tag('form.type');
        $services->set(UrlOfTypeValidator::class)->arg('$allowLocalhost', '%phil_url.allow_localhost%')->tag('validator.constraint_validator');

        if (class_exists(AsTwigFilter::class)) {
            $services->set(UrlExtension::class)
                ->arg('$allowLocalhost', '%phil_url.allow_localhost%')
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
            $services->set(LinkExtension::class)
                ->args([new Reference(LocaleOrigins::class), '%phil_url.allow_localhost%'])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
        }
    }
}
