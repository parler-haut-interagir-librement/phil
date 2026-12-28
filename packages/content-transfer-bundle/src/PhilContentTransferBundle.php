<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle;

use Override;
use Phil\ContentTransfer\Exception\ContentTransferExceptionInterface;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\Identifier;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Strategy;
use Phil\ContentTransferBundle\Application\PackageSource;
use Phil\ContentTransferBundle\Infrastructure\DependencyInjection\ContentTransferServices;
use Phil\ContentTransferBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\SafeHttp\Limits;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The transfers of phil/content-transfer in a Symfony application. On the target site: packages pulled from the export
 * of a configured source site through phil/safe-http, or received from a file, kept in a Doctrine DBAL table until
 * they are previewed and imported, and the identity map in another, so that a second transfer updates instead of
 * copying. On the source site: the export the target sites pull from, behind bearer tokens.
 *
 * ```yaml
 * phil_content_transfer:
 *     import:
 *         target: App\Transfer\TargetSite
 *         sources:
 *             site-a:
 *                 url: 'https://site-a.example/content-transfer/export'
 *                 origin: site-a.example
 *                 token: '%env(SITE_A_TRANSFER_TOKEN)%'
 * ```
 */
final class PhilContentTransferBundle extends AbstractBundle
{
    private const string SOURCE_NAME = '/^[a-z0-9](?:[a-z0-9._-]{0,98}[a-z0-9])?$/D';

    #[Override]
    protected string $extensionAlias = 'phil_content_transfer';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $children
            ->enumNode('store')
                ->info('Where the identity map and the packages received are kept: "doctrine", or "memory" for tests.')
                ->values(['doctrine', 'memory'])
                ->defaultValue('doctrine')
            ->end()
            ->scalarNode('connection')->info('The Doctrine DBAL connection of the tables.')->cannotBeEmpty()->defaultValue('default')->end();

        $this->import($children);
        $this->export($children);
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{store: string, connection: string, import: array{enabled: bool, target: ?string, rules: array{default: string, kinds: array<string, string>, keep_existing: bool}, keep_packages: bool, retention_days: int, http: array{timeout: float, max_duration: float, user_agent: string}, sources: array<string, array{url: string, origin: string, token: string, allow_localhost: bool}>}, export: array{enabled: bool, source: ?string, origin: array{id: string, bases: list<string>, allow_localhost: bool}, tokens: list<string>, max_depth: int, max_bytes: int}} $config */
        ContentTransferServices::register($builder, $config);
    }

    private function import(NodeBuilder $children): void
    {
        $strategies = array_map(static fn (Strategy $strategy): string => $strategy->value, Strategy::cases());

        $children
            ->arrayNode('import')
                ->info("The target site's side: packages received, previewed and imported.")
                ->canBeDisabled()
                ->children()
                    ->scalarNode('target')
                        ->info("The service that finds, creates and updates the application's records, a TargetSiteInterface; the alias of that interface when null.")
                        ->defaultNull()
                    ->end()
                    ->arrayNode('rules')
                        ->info('What the import does with the items of each kind; the roots are always copied.')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->enumNode('default')->values($strategies)->defaultValue(Strategy::Copy->value)->end()
                            ->arrayNode('kinds')
                                ->useAttributeAsKey('kind')
                                ->normalizeKeys(false)
                                ->validate()->ifTrue(static fn (array $kinds): bool => !self::areKinds(array_keys($kinds)))->thenInvalid('A kind is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter; %s holds another.')->end()
                                ->enumPrototype()->values($strategies)->end()
                            ->end()
                            ->booleanNode('keep_existing')->info('Whether an item the target site received before is kept as it is.')->defaultFalse()->end()
                        ->end()
                    ->end()
                    ->booleanNode('keep_packages')->info('Whether a package stays in its table after its import, to be imported again.')->defaultFalse()->end()
                    ->integerNode('retention_days')->info('How long phil:content-transfer:purge leaves a package and its receipt, in days, from the import or, without one, from the reception.')->min(1)->max(3650)->defaultValue(90)->end()
                    ->arrayNode('http')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->floatNode('timeout')->info('How long the source site may stay silent, in seconds.')->min(0.1)->max(Limits::MAX_TIMEOUT)->defaultValue(10.0)->end()
                            ->floatNode('max_duration')->info('How long a pull may take in all, in seconds.')->min(0.1)->max(Limits::MAX_DURATION)->defaultValue(60.0)->end()
                            ->scalarNode('user_agent')
                                ->defaultValue('PhilContentTransfer/0.1')
                                ->validate()->ifTrue(static fn (mixed $agent): bool => !\is_string($agent) || !Limits::isHeaderValue($agent))->thenInvalid('The user agent is one line of text; %s is not.')->end()
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('sources')
                        ->info('The sites packages are pulled from, by a name of their own.')
                        ->useAttributeAsKey('name')
                        ->normalizeKeys(false)
                        ->validate()->ifTrue(static fn (array $sources): bool => [] !== array_filter(array_keys($sources), static fn (int|string $name): bool => 1 !== preg_match(self::SOURCE_NAME, (string) $name)))->thenInvalid('The name of a source is 1 to 100 lowercase letters, digits, ".", "_" or "-"; %s holds another.')->end()
                        ->arrayPrototype()
                            ->validate()->ifTrue(static fn (array $source): bool => !PackageSource::carriesTokenSafely($source['url'] ?? null, true === ($source['allow_localhost'] ?? null)))->thenInvalid('The export of a source is an absolute https address on a public host, without a fragment; http only on localhost, with allow_localhost: %s.')->end()
                            ->children()
                                ->scalarNode('url')->info("The address of the source site's export, on https: the token goes with each pull.")->isRequired()->end()
                                ->scalarNode('origin')
                                    ->info('The identifier of the source site, which every package pulled from it must carry.')
                                    ->isRequired()
                                    ->validate()->ifTrue(static fn (mixed $origin): bool => !self::isValid(static fn (): string => Identifier::site(\is_string($origin) ? $origin : '')))->thenInvalid('The identifier of a site is 1 to 100 lowercase letters, digits, "." or "-"; %s is not.')->end()
                                ->end()
                                ->scalarNode('token')->info('The bearer token the source site expects, from an environment variable.')->isRequired()->cannotBeEmpty()->end()
                                ->booleanNode('allow_localhost')->info('Whether its packages may have base addresses on localhost, for development.')->defaultFalse()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    private function export(NodeBuilder $children): void
    {
        $children
            ->arrayNode('export')
                ->info("The source site's side: the export the target sites pull from.")
                ->canBeEnabled()
                ->validate()->ifTrue(static fn (array $export): bool => true === $export['enabled'] && !self::isOrigin($export['origin'] ?? null))->thenInvalid("The origin of the export is the site's identifier and its base addresses, 1 to 8 absolute http or https addresses without a query or a fragment.")->end()
                ->children()
                    ->scalarNode('source')
                        ->info("The service that reads the application's records as items, a SourceSiteInterface; the alias of that interface when null.")
                        ->defaultNull()
                    ->end()
                    ->arrayNode('origin')
                        ->info('This site: its identifier, and the base addresses its links are recognized by.')
                        ->children()
                            ->stringNode('id')->defaultValue('')->end()
                            ->arrayNode('bases')->stringPrototype()->end()->end()
                            ->booleanNode('allow_localhost')->defaultFalse()->end()
                        ->end()
                    ->end()
                    ->arrayNode('tokens')
                        ->info('The bearer tokens accepted, one per target site, from environment variables; a token under 32 bytes is never accepted.')
                        ->scalarPrototype()->cannotBeEmpty()->end()
                    ->end()
                    ->integerNode('max_depth')->info('The deepest export a target site may ask for.')->min(0)->max(Exporter::MAX_DEPTH)->defaultValue(3)->end()
                    ->integerNode('max_bytes')->info('The budget of the media files of an export in base 64, in bytes: 64 MiB by default and at most.')->min(1)->max(PackageJson::MAX_BYTES)->defaultValue(PackageJson::MAX_BYTES)->end()
                ->end()
            ->end();
    }

    /**
     * @param list<int|string> $kinds
     */
    private static function areKinds(array $kinds): bool
    {
        return array_all($kinds, static fn (int|string $kind): bool => self::isValid(static fn (): string => Identifier::kind((string) $kind)));
    }

    private static function isOrigin(mixed $origin): bool
    {
        if (!\is_array($origin)) {
            return false;
        }

        /** @var array{id: string, bases: list<string>, allow_localhost: bool} $origin as the tree above types it */
        return self::isValid(static fn (): Origin => new Origin($origin['id'], $origin['bases'], $origin['allow_localhost']));
    }

    /**
     * @param callable(): mixed $check a check of the library, which throws on a value it refuses
     */
    private static function isValid(callable $check): bool
    {
        try {
            $check();
        } catch (ContentTransferExceptionInterface) {
            return false;
        }

        return true;
    }
}
