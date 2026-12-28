<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle;

use Override;
use Phil\ExpensesBundle\Application\ConfiguredPolicy;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ExpenseRepository;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Infrastructure\Console\RepeatCommand;
use Phil\ExpensesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use Phil\ExpensesBundle\Infrastructure\Privacy\ExpensePrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Symfony\Component\Config\Definition\Builder\ScalarNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Expense claims under a policy shown to every requester: paid back to the requester or paid to the supplier of an
 * invoice, with private receipts, recoverable taxes and mileage, approved by someone other than the requester —
 * twice above a threshold —, paid, repeated, and published as public amounts.
 *
 * With DoctrineBundle, claims, lines, receipts and journals are mapped and stored.
 *
 * ```yaml
 * phil_expenses:
 *     currency: CAD
 *     policy: |
 *         Keep every receipt above 25 $. Travel is reimbursed at the published rate.
 *     receipt_required_above: '25.00'
 *     second_approval_above: '1000.00'
 *     mileage: { rate: '0.70', unit: km }
 *     taxes: { GST: '5', QST: '9.975' }
 *     categories:
 *         travel: { label: Travel, account: '5200', taxes: [GST, QST] }
 * ```
 */
final class PhilExpensesBundle extends AbstractBundle
{
    /** The tag of phil/privacy-bundle, named here since the bundle does not depend on it. */
    private const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    #[Override]
    protected string $extensionAlias = 'phil_expenses';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('currency')->info('The ISO 4217 code of every claim.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('policy')->info('The text of the policy, shown to every requester before they submit.')->isRequired()->cannotBeEmpty()->end()
                ->append($this->decimal('receipt_required_above', 'A line above this amount needs a receipt; null: none does. A decimal of the currency, quoted.')->defaultValue('0'))
                ->append($this->decimal('second_approval_above', 'A claim above this total needs a second approval, by another person; null: never. A decimal of the currency, quoted.')->defaultNull())
                ->arrayNode('mileage')
                    ->info('The rate the organization publishes for each unit of distance driven; no mileage when unset.')
                    ->canBeUnset()
                    ->children()
                        ->append($this->decimal('rate', 'A decimal of the currency, quoted, two places finer than it at most, such as 0.705.')->isRequired())
                        ->enumNode('unit')->values(['km', 'mi'])->defaultValue('km')->end()
                    ->end()
                ->end()
                ->arrayNode('taxes')
                    ->info('The recoverable taxes the categories name, by code, each with its rate as a percentage such as 9.975.')
                    ->useAttributeAsKey('code')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('categories')
                    ->info('The kinds of expense the policy accepts, by code.')
                    ->isRequired()
                    ->requiresAtLeastOneElement()
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('account')->info('The account of the chart of accounts it is booked to.')->defaultNull()->end()
                            ->arrayNode('taxes')
                                ->info('The codes of the taxes its amounts include that the organization recovers.')
                                ->scalarPrototype()->cannotBeEmpty()->end()
                            ->end()
                            ->append($this->decimal('limit', 'The most one line of it may claim; no limit when null. A decimal of the currency, quoted.')->defaultNull())
                        ->end()
                    ->end()
                ->end()
                ->integerNode('repeat_batch')->info('How many repeating claims one run of the daily command drafts at most.')->defaultValue(500)->min(1)->max(10000)->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilExpensesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\ExpensesBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{currency: string, policy: string, receipt_required_above: string|null, second_approval_above: string|null, mileage?: array{rate: string, unit: string}, taxes: array<array-key, string>, categories: array<array-key, array{label: string, account: string|null, taxes: list<string>, limit: string|null}>, repeat_batch: int} $config */
        $policy = $config;
        unset($policy['repeat_batch']);
        // Read now, so that a policy the configuration gets wrong stops the container from building.
        ConfiguredPolicy::policy($policy);

        $services = $container->services();
        $services->set(ExpensePolicy::class)->factory(ConfiguredPolicy::policy(...))->args([$policy])->public();

        // Every other service reads the claims stored by Doctrine. An application storing them otherwise declares the
        // services itself, with its own ExpenseRepository.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $services->set(DoctrineExpenseRepository::class)->args([service('doctrine.orm.entity_manager')]);
        $services->alias(ExpenseRepository::class, DoctrineExpenseRepository::class)->public();
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(Expenses::class)
            ->args([service(ExpenseRepository::class), service(ExpensePolicy::class), service('event_dispatcher')->nullOnInvalid()])
            ->public();

        if (class_exists(Command::class)) {
            $services->set(RepeatCommand::class)
                ->args([service(Expenses::class), service('clock'), service('doctrine.orm.entity_manager'), $config['repeat_batch']])
                ->tag('console.command');
        }

        if (interface_exists(PersonalDataExporter::class) && $this->hasBundle($builder, 'PhilPrivacyBundle')) {
            $services->set(ExpensePrivacy::class)
                ->args([service(ExpenseRepository::class)])
                ->tag(self::PRIVACY_EXPORTER_TAG);
        }
    }

    /**
     * An amount of the currency, written as a quoted decimal: YAML reads `25.10` as a float, which may not hold it.
     */
    private function decimal(string $name, string $info): ScalarNodeDefinition
    {
        $node = new ScalarNodeDefinition($name);
        $node->info($info)
            ->beforeNormalization()->ifTrue(static fn (mixed $value): bool => \is_int($value))->then(static fn (int $value): string => (string) $value)->end()
            ->validate()->ifTrue(static fn (mixed $value): bool => null !== $value && !\is_string($value))->thenInvalid("%s is not a quoted decimal, such as '25.00'.")->end();

        return $node;
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
