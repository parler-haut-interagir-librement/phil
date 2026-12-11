<?php

declare(strict_types=1);

namespace Phil\TradeInBundle;

use Override;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\TradeInBundle\Application\Buylist;
use Phil\TradeInBundle\Application\Port\CreditPayout;
use Phil\TradeInBundle\Application\Port\TradedInStock;
use Phil\TradeInBundle\Application\Port\TradeInTransactions;
use Phil\TradeInBundle\Application\PurchaseRegister;
use Phil\TradeInBundle\Application\TradeInDesk;
use Phil\TradeInBundle\Domain\IdentityPolicy;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalBuylistRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalTradeInRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\TradeInBundle\Infrastructure\Doctrine\TradeInSchemaListener;
use Phil\TradeInBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryBuylistRepository;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryTradeInRepository;
use Phil\TradeInBundle\Infrastructure\StoredValue\StoreCreditPayout;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Trade-in of used items: a buylist priced per item and condition, a quote estimated from what the seller declares, an
 * inspection that prices what the shop sees, and a payment in store credit through phil/commerce-stored-value-bundle,
 * raised by a bonus, or in cash to a seller whose identity was checked, kept in a purchase register.
 *
 * ```yaml
 * phil_trade_in:
 *     credit_bonus_percent: '25'
 *     quote_validity_days: 7
 *     identity_required: always
 *     stock: App\TradeIn\UsedStock
 * ```
 */
final class PhilTradeInBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_trade_in';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where trade-ins and the buylist are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables; the one of phil/commerce-stored-value-bundle commits the credit with the payment.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('credit_bonus_percent')
                    ->info('The share added to the cash price when the seller takes store credit, as a decimal percentage from "0" to "100".')
                    ->defaultValue('0')
                ->end()
                ->integerNode('quote_validity_days')
                    ->info('The days during which an inspection keeps the quoted prices.')
                    ->min(0)
                    ->max(365)
                    ->defaultValue(14)
                ->end()
                ->enumNode('identity_required')
                    ->info('When the seller\'s identity is checked: "cash", for cash payments only, or "always".')
                    ->values(array_map(static fn (IdentityPolicy $policy): string => $policy->value, IdentityPolicy::cases()))
                    ->defaultValue(IdentityPolicy::Cash->value)
                ->end()
                ->scalarNode('stock')
                    ->info('The service, a TradedInStock, that takes the items of a paid trade-in into stock; none until it is named.')
                    ->defaultNull()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, credit_bonus_percent: string, quote_validity_days: int, identity_required: string, stock: ?string} $config */
        $builder->setParameter('phil_trade_in.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        // Refused when the container is built rather than at the first trade-in.
        CreditBonus::ofPercent($config['credit_bonus_percent']);

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryTradeInRepository::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(TradeInRepository::class, InMemoryTradeInRepository::class)->public();
            $services->set(InMemoryBuylistRepository::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(BuylistRepository::class, InMemoryBuylistRepository::class)->public();
            $services->set(ImmediateTransactions::class);
            $services->alias(TradeInTransactions::class, ImmediateTransactions::class);
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalTradeInRepository::class)->args([$connection]);
            $services->alias(TradeInRepository::class, DbalTradeInRepository::class)->public();
            $services->set(DbalBuylistRepository::class)->args([$connection]);
            $services->alias(BuylistRepository::class, DbalBuylistRepository::class)->public();
            $services->set(TradeInSchemaListener::class)->args([$connection])->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            $services->set(DbalTransactions::class)->args([$connection]);
            $services->alias(TradeInTransactions::class, DbalTransactions::class);
        }

        if (null !== $config['stock']) {
            $services->alias(TradedInStock::class, $config['stock']);
        }

        $services->set(StoreCreditPayout::class)->args([new Reference(StoreCredits::class)]);
        $services->alias(CreditPayout::class, StoreCreditPayout::class);
        $services->set('phil_trade_in.clock', Clock::class)->factory(Clock::get(...));
        $services->set('phil_trade_in.credit_bonus', CreditBonus::class)->factory(CreditBonus::ofPercent(...))->args([$config['credit_bonus_percent']]);
        $services->set(Buylist::class)->args([new Reference(BuylistRepository::class), new Reference('phil_trade_in.credit_bonus')])->public();
        $services->set(PurchaseRegister::class)->args([new Reference(TradeInRepository::class)])->public();
        $services->set(TradeInDesk::class)->args([
            new Reference(TradeInRepository::class),
            new Reference(BuylistRepository::class),
            new Reference(TradeInTransactions::class),
            new Reference(CreditPayout::class),
            new Reference('phil_trade_in.clock'),
            new Reference('phil_trade_in.credit_bonus'),
            $config['quote_validity_days'],
            IdentityPolicy::from($config['identity_required']),
            null === $config['stock'] ? null : new Reference(TradedInStock::class),
        ])->public();
    }
}
