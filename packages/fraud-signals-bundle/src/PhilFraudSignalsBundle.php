<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle;

use Override;
use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Signal\Velocity;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;
use Phil\FraudSignalsBundle\Infrastructure\DependencyInjection\FraudSignalsServices;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\IntegerNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Uri\WhatWg\Url;

/**
 * The fraud signals of phil/fraud-signals in a Symfony application: the signals and the policy from configuration, the
 * velocity counters in a cache pool every worker shares, the lists read from files that a command downloads.
 *
 * ```yaml
 * phil_fraud_signals:
 *     policy: { observe: true }
 *     signals:
 *         country_mismatches: [{ first: billing, second: shipping, weight: 25 }]
 *         velocity: { shipping-address: { limit: 3, window: 86400, weight: 30 } }
 *         ip_lists: { tor: { url: 'https://…', weight: 10 } }
 * ```
 *
 * @phpstan-import-type Config from FraudSignalsServices
 */
final class PhilFraudSignalsBundle extends AbstractBundle
{
    /** The name of a list, as the library takes it. */
    private const string LIST_NAME = '/^[a-z0-9][a-z0-9-]{0,31}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_fraud_signals';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(SignalInterface::class)->addTag(FraudSignalsServices::SIGNAL_TAG);
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();

        $children
            ->scalarNode('secret')
                ->info('The secret the velocity digests are keyed by, at least 32 bytes; a key of its own is derived from it.')
                ->cannotBeEmpty()
                ->defaultValue('%kernel.secret%')
            ->end()
            ->arrayNode('policy')
                ->addDefaultsIfNotSet()
                ->validate()
                    ->ifTrue(static fn (array $policy): bool => $policy['hold'] < $policy['review'])
                    ->thenInvalid('The hold score is at least the review score.')
                ->end()
                ->children()
                    ->integerNode('review')->info('The score from which a submission is reviewed, up to the hold score.')->min(1)->defaultValue(30)->end()
                    ->integerNode('hold')->info('The score from which a submission is held, up to 100.')->max(100)->defaultValue(70)->end()
                    ->booleanNode('observe')->info('Whether every signal is only observed: the decision stays "accept", a warning says what it would have been; true until the application has set its scores.')->defaultTrue()->end()
                    ->arrayNode('observing')
                        ->info('The names of the signals observed one by one while the others decide, such as "ip.tor".')
                        ->scalarPrototype()->end()
                    ->end()
                ->end()
            ->end()
            ->scalarNode('store')
                ->info('Where the velocity signals count: "cache", a pool every worker shares, "memory" for one process, or the id of a service that implements CounterStoreInterface.')
                ->cannotBeEmpty()
                ->defaultValue('cache')
            ->end()
            ->scalarNode('cache_pool')
                ->info('The cache pool of the counters; Redis or Valkey when several servers answer.')
                ->cannotBeEmpty()
                ->defaultValue('cache.app')
            ->end()
            ->scalarNode('lock_factory')
                ->info('The lock factory that keeps two workers from counting one key at once; none when null or absent.')
                ->defaultValue('lock.factory')
            ->end()
            ->scalarNode('lists_directory')
                ->info('Where the lists are kept, each in a file named after its signal, such as "ip.tor.txt".')
                ->cannotBeEmpty()
                ->defaultValue('%kernel.project_dir%/var/fraud-signals')
            ->end()
            ->scalarNode('http_client')
                ->info('The HTTP client the command downloads the lists with; a client of its own when the service is absent.')
                ->cannotBeEmpty()
                ->defaultValue('http_client')
            ->end();

        $signals = $children->arrayNode('signals')->addDefaultsIfNotSet()->children();
        $this->countryMismatches($signals);
        $this->cardAttempts($signals);
        $this->velocity($signals);
        $this->lists($signals->arrayNode('ip_lists'), 'The IP address lists, by name: Tor exit nodes, hosting providers, VPNs.', IpRangeList::MAX_RANGES);
        $this->lists($signals->arrayNode('email_domain_lists'), 'The email domain lists, by name: disposable address services.', DomainList::MAX_DOMAINS);
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        FraudSignalsServices::register($builder, $config);
    }

    /**
     * @param NodeBuilder<ArrayNodeDefinition> $signals
     */
    private function countryMismatches(NodeBuilder $signals): void
    {
        $sources = array_map(static fn (CountrySource $source): string => $source->value, CountrySource::cases());

        $signals->arrayNode('country_mismatches')
            ->info('The pairs of countries that should agree, such as the billing and shipping addresses.')
            ->validate()
                ->ifTrue($this->repeatsAPair(...))
                ->thenInvalid('Each pair of countries is compared once.')
            ->end()
            ->arrayPrototype()
                ->validate()
                    ->ifTrue(static fn (array $pair): bool => $pair['first'] === $pair['second'])
                    ->thenInvalid('A country mismatch compares two different sources.')
                ->end()
                ->children()
                    ->enumNode('first')->values($sources)->isRequired()->end()
                    ->enumNode('second')->values($sources)->isRequired()->end()
                    ->append($this->weight())
                ->end()
            ->end()
        ->end();
    }

    /**
     * @param NodeBuilder<ArrayNodeDefinition> $signals
     */
    private function cardAttempts(NodeBuilder $signals): void
    {
        $signals->arrayNode('card_attempts')
            ->info('Many card attempts on one order.')
            ->canBeEnabled()
            ->children()
                ->integerNode('threshold')->info('The attempts from which the signal finds something.')->min(2)->max(Submission::MAX_CARD_ATTEMPTS)->defaultValue(4)->end()
                ->append($this->weight(40))
            ->end()
        ->end();
    }

    /**
     * @param NodeBuilder<ArrayNodeDefinition> $signals
     */
    private function velocity(NodeBuilder $signals): void
    {
        $keys = array_map(static fn (VelocityKey $key): string => $key->value, VelocityKey::cases());

        $signals->arrayNode('velocity')
            ->info(\sprintf('The submissions that share one fact, by fact: %s.', implode(', ', $keys)))
            ->useAttributeAsKey('key')
            ->normalizeKeys(false)
            ->validate()
                ->ifTrue(static fn (array $velocities): bool => [] !== array_diff(array_keys($velocities), $keys))
                ->thenInvalid(\sprintf('A velocity counts one of %s.', implode(', ', $keys)))
            ->end()
            ->arrayPrototype()
                ->children()
                    ->integerNode('limit')->info('The submissions a window allows; the next ones are found.')->min(1)->max(Velocity::MAX_LIMIT)->isRequired()->end()
                    ->integerNode('window')->info('The length of a window, in seconds.')->min(1)->max(Velocity::MAX_WINDOW_SECONDS)->isRequired()->end()
                    ->append($this->weight())
                ->end()
            ->end()
        ->end();
    }

    /**
     * The weight of a signal, 1 to 100: required, unless it has a default.
     */
    private function weight(?int $default = null): IntegerNodeDefinition
    {
        $weight = new IntegerNodeDefinition('weight')->min(1)->max(100);

        return null === $default ? $weight->isRequired() : $weight->defaultValue($default);
    }

    /**
     * @param list<array{first: string, second: string, weight: int}> $pairs
     */
    private function repeatsAPair(array $pairs): bool
    {
        $sources = array_map(static fn (array $pair): array => [$pair['first'], $pair['second']], $pairs);

        return \count($sources) !== \count(array_unique($sources, \SORT_REGULAR));
    }

    private static function isHttps(mixed $url): bool
    {
        $parsed = \is_string($url) ? Url::parse($url) : null;

        // A special scheme such as https has a host by the WHATWG standard, or does not parse.
        return $parsed instanceof Url && 'https' === $parsed->getScheme();
    }

    private function lists(ArrayNodeDefinition $node, string $info, int $maxEntries): void
    {
        $node
            ->info($info)
            ->useAttributeAsKey('name')
            ->normalizeKeys(false)
            ->validate()
                ->ifTrue(static fn (array $lists): bool => [] !== array_filter(array_keys($lists), static fn (int|string $name): bool => 1 !== preg_match(self::LIST_NAME, (string) $name)))
                ->thenInvalid('The name of a list is 1 to 32 lowercase letters, digits and hyphens.')
            ->end()
            ->arrayPrototype()
                ->children()
                    ->scalarNode('url')
                        ->info('Where the command downloads the list, over HTTPS; null when the application writes the file itself.')
                        ->defaultNull()
                        ->validate()
                            ->ifTrue(static fn (mixed $url): bool => null !== $url && !self::isHttps($url))
                            ->thenInvalid('A list is downloaded over HTTPS: %s is not an https:// address.')
                        ->end()
                    ->end()
                    ->scalarNode('file')->info('The file of the list; in the lists directory, named after its signal, when null.')->defaultNull()->end()
                    ->append($this->weight())
                    ->integerNode('max_entries')->info('The entries the list may hold, to lower the bound of the library.')->min(1)->max($maxEntries)->defaultValue($maxEntries)->end()
                ->end()
            ->end()
        ->end();
    }
}
