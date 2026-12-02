<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermSourceInterface;
use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Infrastructure\Console\AuditCommand;
use Phil\GlossaryBundle\Infrastructure\Doctrine\DoctrineTermRepository;
use Phil\GlossaryBundle\Infrastructure\Doctrine\ForgetChangedTerms;
use Phil\GlossaryBundle\Infrastructure\Doctrine\TablePrefixListener;
use Phil\GlossaryBundle\Infrastructure\Memory\InMemoryTermRepository;
use Phil\GlossaryBundle\Infrastructure\Repository\RepositoryTermSource;
use Phil\GlossaryBundle\Infrastructure\Routing\NoTermUrls;
use Phil\GlossaryBundle\Infrastructure\Routing\RouteTermUrls;
use Phil\GlossaryBundle\Integration\Twig\GlossaryExtension;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Glossaries in a Symfony application: their terms in Doctrine, read through a cache pool; the terms linked in texts
 * to their definitions on the application's glossary page; the spellings to correct in drafts; a console audit; and
 * Twig filters, functions and a page template.
 *
 * ```yaml
 * phil_glossary:
 *     page:
 *         route: app_glossary
 *         locale_parameter: _locale
 * ```
 */
final class PhilGlossaryBundle extends AbstractBundle
{
    private const string KEY = '/^[a-z0-9][a-z0-9_-]{0,63}$/D';

    private const string ELEMENT = '/^[a-zA-Z][a-zA-Z0-9-]{0,31}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_glossary';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('store')
                    ->info('Where the terms are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the table.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('The start of the name of the table of the terms, followed by "_term".')
                    ->defaultValue(TablePrefixListener::DEFAULT)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $prefix))->thenInvalid('A table prefix is 1 to 41 lowercase letters, digits or "_", starting with a letter; %s is not.')->end()
                ->end()
                ->scalarNode('source')
                    ->info('The service, a TermSourceInterface, the entries are read from; the store behind the cache pool when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('default_glossary')
                    ->info('The glossary read when a call names none.')
                    ->defaultValue('default')
                    ->validate()->ifTrue(static fn (mixed $key): bool => !\is_string($key) || 1 !== preg_match(self::KEY, $key))->thenInvalid('A glossary key is 1 to 64 lowercase letters, digits, "-" or "_", starting with a letter or a digit; %s is not.')->end()
                ->end()
                ->scalarNode('default_locale')
                    ->info("The locale of Twig outside a request; the kernel's default locale when null.")
                    ->defaultNull()
                ->end()
                ->arrayNode('page')
                    ->info('The route of the glossary page, which the terms link to with their slug as the fragment.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('route')->info('The route name; the terms are marked without a link when null.')->defaultNull()->end()
                        ->scalarNode('locale_parameter')->info('The route parameter that receives the locale, as "_locale".')->defaultNull()->end()
                        ->scalarNode('glossary_parameter')->info('The route parameter that receives the glossary key.')->defaultNull()->end()
                        ->booleanNode('absolute')->info('Whether the addresses are absolute, for texts sent away from the site.')->defaultFalse()->end()
                    ->end()
                ->end()
                ->scalarNode('term_urls')
                    ->info('The service, a TermUrlsInterface, that gives the address of each term, in place of the route above.')
                    ->defaultNull()
                ->end()
                ->arrayNode('linking')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('first_only')->info('Whether only the first spelling of each term in a text is linked.')->defaultTrue()->end()
                        ->integerNode('max_links')->info('The most links one text receives.')->min(1)->max(1000)->defaultValue(GlossaryLinker::MAX_LINKS)->end()
                        ->integerNode('max_length')->info('The longest text read, in bytes; a longer one is left as it is.')->min(1)->max(10_000_000)->defaultValue(GlossaryLinker::MAX_LENGTH)->end()
                        ->arrayNode('skip')
                            ->info('More elements whose content is not linked, beside headings, links, code and form controls.')
                            ->scalarPrototype()
                                ->validate()->ifTrue(static fn (mixed $name): bool => !\is_string($name) || 1 !== preg_match(self::ELEMENT, $name))->thenInvalid('An element name is a letter then up to 31 letters, digits or "-"; %s is not.')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('spelling')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('skip')
                            ->info('More elements whose content is not corrected, beside quotations, code and form controls.')
                            ->scalarPrototype()
                                ->validate()->ifTrue(static fn (mixed $name): bool => !\is_string($name) || 1 !== preg_match(self::ELEMENT, $name))->thenInvalid('An element name is a letter then up to 31 letters, digits or "-"; %s is not.')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('cache')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('pool')->info('The cache pool of the compiled glossaries; read from the source and compiled on each request when null.')->defaultValue('cache.app')->end()
                        ->integerNode('lifetime')->info('How long a compiled glossary stays in the pool, in seconds.')->min(1)->defaultValue(3600)->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilGlossaryBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\GlossaryBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{store: string, entity_manager: string, table_prefix: string, source: ?string, default_glossary: string, default_locale: ?string, page: array{route: ?string, locale_parameter: ?string, glossary_parameter: ?string, absolute: bool}, term_urls: ?string, linking: array{first_only: bool, max_links: int, max_length: int, skip: list<string>}, spelling: array{skip: list<string>}, cache: array{pool: ?string, lifetime: int}} $config */
        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryTermRepository::class)->public();
            $services->alias(TermRepositoryInterface::class, InMemoryTermRepository::class)->public();
        } else {
            $manager = $config['entity_manager'];
            $services->set(DoctrineTermRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $manager))]);
            $services->alias(TermRepositoryInterface::class, DoctrineTermRepository::class)->public();
            $services->set(TablePrefixListener::class)->args([$config['table_prefix']])->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

            $forget = $services->set(ForgetChangedTerms::class)->args([new Reference(Glossary::class)]);

            foreach (['postPersist', 'postUpdate', 'postRemove'] as $event) {
                $forget->tag('doctrine.orm.entity_listener', ['event' => $event, 'entity' => Term::class, 'method' => $event, 'entity_manager' => $manager, 'lazy' => true]);
            }
        }

        $services->set(RepositoryTermSource::class)->args([new Reference(TermRepositoryInterface::class)]);
        $services->alias(TermSourceInterface::class, $config['source'] ?? RepositoryTermSource::class)->public();

        if (null !== $config['term_urls']) {
            $services->alias(TermUrlsInterface::class, $config['term_urls'])->public();
        } elseif (null !== $config['page']['route']) {
            $services->set(RouteTermUrls::class)->args([
                new Reference('router'),
                $config['page']['route'],
                $config['page']['locale_parameter'],
                $config['page']['glossary_parameter'],
                $config['page']['absolute'] ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH,
            ]);
            $services->alias(TermUrlsInterface::class, RouteTermUrls::class)->public();
        } else {
            $services->set(NoTermUrls::class);
            $services->alias(TermUrlsInterface::class, NoTermUrls::class)->public();
        }

        $services->set(GlossaryLinker::class)->args([
            new Reference(TermUrlsInterface::class),
            $config['linking']['first_only'],
            $config['linking']['max_links'],
            $config['linking']['max_length'],
            array_values(array_unique([...GlossaryLinker::SKIPPED, ...array_map(strtolower(...), $config['linking']['skip'])])),
        ]);
        $services->set(SpellingCheck::class)->args([
            $config['linking']['max_length'],
            array_values(array_unique([...SpellingCheck::SKIPPED, ...array_map(strtolower(...), $config['spelling']['skip'])])),
        ]);

        $services->set(Glossary::class)
            ->args([
                new Reference(TermSourceInterface::class),
                new Reference(TermUrlsInterface::class),
                new Reference(GlossaryLinker::class),
                new Reference(SpellingCheck::class),
                $config['default_glossary'],
                null === $config['cache']['pool'] ? null : new Reference($config['cache']['pool']),
                $config['cache']['lifetime'],
            ])
            ->tag('kernel.reset', ['method' => 'reset'])
            ->public();

        $services->set('phil_glossary.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Terms::class)
            ->args([new Reference(TermRepositoryInterface::class), new Reference(Glossary::class), new Reference('phil_glossary.clock')])
            ->public();

        $services->set(AuditCommand::class)->args([new Reference(Glossary::class)])->tag('console.command');

        if (class_exists(AsTwigFilter::class)) {
            $services->set(GlossaryExtension::class)
                ->args([new Reference(Glossary::class), $config['default_locale'] ?? '%kernel.default_locale%'])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime')
                ->tag('kernel.locale_aware');
        }
    }
}
