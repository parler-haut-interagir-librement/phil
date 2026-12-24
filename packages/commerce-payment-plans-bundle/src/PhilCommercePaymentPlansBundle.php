<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommercePaymentPlansBundle\Application\ConfiguredTerms;
use Phil\CommercePaymentPlansBundle\Application\PaymentPlans;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\DbalPaymentPlans;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\CommercePaymentPlansBundle\Infrastructure\InMemory\InMemoryPaymentPlans;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Orders paid in instalments through the deferred sales of phil/commerce-bundle: terms with a number of instalments, a
 * minimum order total, a deadline and a correction period; nothing ships before the last instalment.
 *
 * ```yaml
 * phil_commerce_payment_plans:
 *     plans:
 *         three_months:
 *             instalments: 3
 *             interval: P1M
 *             currency: CAD
 *             minimum: '150.00'
 *             deadline: '2027-06-30'
 *             grace_days: 7
 * ```
 *
 * @phpstan-import-type TermsConfig from ConfiguredTerms
 *
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, plans: array<array-key, TermsConfig>}
 */
final class PhilCommercePaymentPlansBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_commerce_payment_plans';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $children
            ->booleanNode('enabled')
                ->info("Registers the bundle's services.")
                ->defaultTrue()
            ->end()
            ->enumNode('store')
                ->info('Where the plans are kept: "doctrine", or "memory" for tests.')
                ->values(['doctrine', 'memory'])
                ->defaultValue('doctrine')
            ->end()
            ->scalarNode('connection')
                ->info('The DBAL connection of the tables of the plans.')
                ->cannotBeEmpty()
                ->defaultValue('default')
            ->end();

        $children->arrayNode('plans')
            ->info('The terms offered at checkout, by name; a change reaches only the orders placed after it.')
            // A name keeps its hyphens: the application asks for the terms by it.
            ->normalizeKeys(false)
            ->useAttributeAsKey('name')
            ->arrayPrototype()
                ->children()
                    ->integerNode('instalments')
                        ->info('How many instalments, the first paid at checkout.')
                        ->isRequired()
                        ->min(PlanTerms::MIN_INSTALMENTS)
                        ->max(PlanTerms::MAX_INSTALMENTS)
                    ->end()
                    ->scalarNode('interval')
                        ->info('The time between two instalments, an ISO 8601 duration of days, weeks, months or years.')
                        ->defaultValue('P1M')
                    ->end()
                    ->scalarNode('currency')->info('The ISO 4217 code of the orders offered the plan.')->isRequired()->cannotBeEmpty()->end()
                    ->scalarNode('minimum')
                        ->info('The smallest order total offered the plan, taxes and shipping included, as a decimal.')
                        ->defaultValue('0')
                        ->beforeNormalization()->ifTrue($this->isNumber(...))->then($this->decimal(...))->end()
                    ->end()
                    ->scalarNode('deadline')
                        ->info('The latest any instalment may fall, a date or a moment: fewer instalments are offered as it nears.')
                        ->defaultNull()
                    ->end()
                    ->integerNode('grace_days')
                        ->info('How many days after its due date a declined instalment may still be paid before the plan defaults.')
                        ->defaultValue(7)
                        ->min(0)
                        ->max(PlanTerms::MAX_GRACE_DAYS)
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_commerce_payment_plans.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        // Read now, so that terms the configuration gets wrong stop the container from building.
        new ConfiguredTerms($config['plans']);

        if ('memory' === $config['store']) {
            $builder->register(InMemoryPaymentPlans::class, InMemoryPaymentPlans::class)->addTag('kernel.reset', ['method' => 'reset']);
            $builder->setAlias(PaymentPlanRepository::class, InMemoryPaymentPlans::class)->setPublic(true);
        } else {
            $connection = new Reference('doctrine.dbal.'.$config['connection'].'_connection');
            $builder->register(DbalPaymentPlans::class, DbalPaymentPlans::class)->setArguments([$connection]);
            $builder->setAlias(PaymentPlanRepository::class, DbalPaymentPlans::class)->setPublic(true);

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $builder->register(SchemaListener::class, SchemaListener::class)
                    ->setArguments([$connection])
                    ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        $builder->register(ConfiguredTerms::class, ConfiguredTerms::class)->setArguments([$config['plans']]);
        $builder->register(PaymentPlans::class, PaymentPlans::class)
            ->setArguments([
                new Reference(PaymentPlanRepository::class),
                new Reference(ConfiguredTerms::class),
                new Reference(DeferredSales::class),
                new Reference(Payments::class),
                new Reference(PaymentRepository::class),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            // Tagged here: autoconfiguration does not reach the definitions of a bundle.
            ->addTag(PhilCommerceBundle::FROZEN_ORDERS_TAG)
            ->setPublic(true);
    }

    /**
     * Whether an amount was written as a number, without quotes: it is read as its decimal.
     */
    private function isNumber(mixed $value): bool
    {
        return \is_int($value) || \is_float($value);
    }

    private function decimal(int|float $value): string
    {
        return (string) $value;
    }
}
