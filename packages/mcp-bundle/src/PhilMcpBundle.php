<?php

declare(strict_types=1);

namespace Phil\McpBundle;

use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\McpBundle\Infrastructure\DependencyInjection\McpServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The site's rules for the MCP servers of symfony/mcp-bundle: the tools each module declares, off by default, for
 * access tokens — of phil/api-keys-bundle or OAuth 2.1 — holding their scope, within a rate limit, read-only unless
 * allowed, each write approved by a person, and the lethal trifecta refused.
 *
 * ```yaml
 * phil_mcp:
 *     enabled: true
 * ```
 *
 * @phpstan-import-type Config from McpServices
 */
final class PhilMcpBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = McpServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info('Whether agents may call the tools at all; off until the site turns it on.')->defaultFalse()->end()
                ->scalarNode('access_scope')->info('The scope of phil/api-keys-bundle an API token needs to call any tool, besides the scope of the tool.')->cannotBeEmpty()->defaultValue('mcp')->end()
                ->booleanNode('allow_writes')->info("Whether the tools that change the site are offered; each call of one still waits for a person's approval.")->defaultFalse()->end()
                ->booleanNode('allow_lethal_trifecta')->info('Whether one session may combine private data, outside text and a way to send data out. Leave it off.')->defaultFalse()->end()
                ->integerNode('approval_ttl')->info('How many seconds an approval waits for its decision, then for its call.')->min(60)->defaultValue(900)->end()
                ->arrayNode('rate_limit')->info('The tool calls an API token may make, on a sliding window.')->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('limit')->min(1)->defaultValue(60)->end()
                        ->scalarNode('interval')->info('A duration PHP reads, such as "1 minute".')->cannotBeEmpty()->defaultValue('1 minute')->end()
                    ->end()
                ->end()
                ->scalarNode('rate_limiter')->info('A rate limiter factory of symfony/rate-limiter to use instead of rate_limit, by its service id.')->defaultNull()->end()
                ->scalarNode('cache')->info('The PSR-6 cache pool of the approvals and of the built-in rate limit.')->cannotBeEmpty()->defaultValue('cache.app')->end()
                ->scalarNode('clock')->info('The PSR-20 clock of the approvals.')->cannotBeEmpty()->defaultValue('clock')->end()
                ->scalarNode('lock_factory')->info('The LockFactory of symfony/lock that lets one process at a time use or decide the approvals.')->cannotBeEmpty()->defaultValue('lock.factory')->end()
                ->booleanNode('require_access_token')->info('Whether the endpoints of symfony/mcp-bundle refuse a request no access token granting access_scope authenticated, as an OAuth 2.1 resource server.')->defaultTrue()->end()
                ->arrayNode('audit')->info('The decisions on the calls in the trail of phil/audit-bundle, when it is installed.')->canBeDisabled()
                    ->children()
                        ->scalarNode('segment')->info('The segment of the trail.')->cannotBeEmpty()->defaultValue('mcp')->end()
                    ->end()
                ->end()
                ->arrayNode('page')->info('The page where the owner of the tokens approves the calls of their agents.')->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('layout')->info('The Twig layout around the page; it fills the blocks "title" and "main".')->cannotBeEmpty()->defaultValue('@PhilMcp/layout.html.twig')->end()
                    ->end()
                ->end()
                ->arrayNode('local_scopes')->info('The scopes of a server run over STDIO from the console, which no API token authenticates; none by default.')->scalarPrototype()->cannotBeEmpty()->end()->defaultValue([])->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        /** @var Config $config */
        McpServices::register($builder, $config, audit: \is_array($bundles) && \array_key_exists('PhilAuditBundle', $bundles) && class_exists(AuditTrail::class));
    }
}
