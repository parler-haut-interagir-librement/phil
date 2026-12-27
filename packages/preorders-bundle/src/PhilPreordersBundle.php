<?php

declare(strict_types=1);

namespace Phil\PreordersBundle;

use DateInterval;
use Exception;
use Override;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Domain\Deferred\StockCommitment;
use Phil\PreordersBundle\Application\Port\DeferredBilling;
use Phil\PreordersBundle\Application\Port\UnitOfWork;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Infrastructure\Commerce\CommerceDeferredBilling;
use Phil\PreordersBundle\Infrastructure\Console\ReleaseCommand;
use Phil\PreordersBundle\Infrastructure\Console\RemindCommand;
use Phil\PreordersBundle\Infrastructure\Doctrine\DbalPreorderStore;
use Phil\PreordersBundle\Infrastructure\Doctrine\DoctrineUnitOfWork;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderSchemaListener;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Pre-orders billed at release: a release announced with an estimated date, orders that wait for it with a deposit
 * and stay editable until it locks, their balances called in batches when it comes out, lines delivered on purchase
 * beside those held until then; buyers reminded before the lock, a soft close that may be moved or undone. Paid through
 * the deferred sales of phil/commerce-bundle.
 *
 * ```yaml
 * phil_preorders:
 *     store: doctrine
 *     connection: default
 *     stock_commitment: on_balance
 *     notice_period: P7D
 *     reminder_interval: P7D
 *     reminder_lead: P14D
 *     notice_retry: PT1H
 * ```
 *
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, stock_commitment: string, notice_period: string, reminder_interval: string, reminder_lead: string, notice_retry: string}
 */
final class PhilPreordersBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_preorders';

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
                    ->info('Where the releases and pre-orders are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->enumNode('stock_commitment')
                    ->info('When a pre-order holds its stock: "on_order", once placed, or "on_balance", once paid in full.')
                    ->values(['on_order', 'on_balance'])
                    ->defaultValue('on_balance')
                ->end()
                ->append($this->duration('notice_period', 'How long after the release notice the balance is called, an ISO 8601 duration: a week by default, "PT0S" to call it at the next batch.', Preorders::DEFAULT_NOTICE_PERIOD, 'notice period'))
                ->append($this->duration('reminder_interval', 'The least time between two reminders of the lock to a buyer, counted from the placement, an ISO 8601 duration: a week by default.', Preorders::DEFAULT_REMINDER_INTERVAL, 'reminder interval'))
                ->append($this->duration('reminder_lead', 'How long before the lock the reminders start, an ISO 8601 duration: two weeks by default.', Preorders::DEFAULT_REMINDER_LEAD, 'reminder lead'))
                ->append($this->duration('notice_retry', 'How long a release notice, or a pre-order billed, lapsed or cancelled, waits to be confirmed before the application is told again, an ISO 8601 duration: an hour by default.', Preorders::DEFAULT_NOTICE_RETRY, 'notice retry'))
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_preorders.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryPreorderStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(PreorderStore::class, InMemoryPreorderStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalPreorderStore::class)->args([$connection]);
            $services->alias(PreorderStore::class, DbalPreorderStore::class)->public();
            $services->set(PreorderSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $services->set(CommerceDeferredBilling::class)
            ->args([new Reference(DeferredSales::class), StockCommitment::from($config['stock_commitment'])]);
        $services->alias(DeferredBilling::class, CommerceDeferredBilling::class);
        // The entity manager the deferred sales of phil/commerce-bundle are kept in, whatever the store.
        $services->set(DoctrineUnitOfWork::class)->args([new Reference('doctrine.orm.entity_manager'), new Reference('doctrine')]);
        $services->alias(UnitOfWork::class, DoctrineUnitOfWork::class);
        $services->set(Preorders::class)
            ->args([
                new Reference(PreorderStore::class),
                new Reference(DeferredBilling::class),
                new Reference(UnitOfWork::class),
                new Reference(ClockInterface::class),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Definition(DateInterval::class, [$config['notice_period']]),
                new Definition(DateInterval::class, [$config['reminder_interval']]),
                new Definition(DateInterval::class, [$config['reminder_lead']]),
                new Definition(DateInterval::class, [$config['notice_retry']]),
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->tag('monolog.logger', ['channel' => 'phil_preorders'])
            ->public();
        $services->set(ReleaseCommand::class)
            ->args([new Reference(Preorders::class)])
            ->tag('console.command', ['command' => 'phil:preorders:release', 'description' => 'Brings a release out, tells its buyers and bills their pre-orders']);
        $services->set(RemindCommand::class)
            ->args([new Reference(Preorders::class)])
            ->tag('console.command', ['command' => 'phil:preorders:remind', 'description' => 'Reminds the buyers of a release that it locks soon']);
    }

    private function duration(string $name, string $info, string $default, string $label): ScalarNodeDefinition
    {
        return new ScalarNodeDefinition($name)
            ->info($info)
            ->defaultValue($default)
            ->validate()
                ->ifTrue(static fn (mixed $period): bool => !\is_string($period) || !self::isDuration($period))
                ->thenInvalid(\sprintf('The %s %%s is not an ISO 8601 duration such as "P1D".', $label))
            ->end();
    }

    private static function isDuration(string $period): bool
    {
        try {
            new DateInterval($period);
        } catch (Exception) {
            return false;
        }

        return true;
    }
}
