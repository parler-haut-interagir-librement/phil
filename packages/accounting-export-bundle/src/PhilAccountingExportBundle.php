<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle;

use Override;
use Phil\AccountingExportBundle\Application\AccountingExporter;
use Phil\AccountingExportBundle\Application\Contract\JournalFormat;
use Phil\AccountingExportBundle\Application\Port\PayoutSource;
use Phil\AccountingExportBundle\Domain\Service\PayoutJournal;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Infrastructure\Console\ExportCommand;
use Phil\AccountingExportBundle\Infrastructure\Format\BeancountJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\CsvJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\LedgerJournalFormat;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The sales and payments of the store as entries of the accounting: one balanced entry per payout of the payment
 * processor, its accounts named by configuration, written as CSV, Beancount or Ledger.
 *
 * ```yaml
 * phil_accounting_export:
 *     source: App\Accounting\StripePayouts
 *     accounts:
 *         taxes: { GST: 'Liabilities:Taxes:GST', QST: 'Liabilities:Taxes:QST' }
 * ```
 */
final class PhilAccountingExportBundle extends AbstractBundle
{
    public const string FORMAT_TAG = 'phil_accounting_export.format';

    #[Override]
    protected string $extensionAlias = 'phil_accounting_export';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('source')
                    ->info('The service, a PayoutSource, that reads the payouts of the processor; the exporter is registered once it is named.')
                    ->defaultNull()
                ->end()
                ->arrayNode('accounts')
                    ->info('The accounts each part of a payout is posted to.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('bank')->info('Where the processor deposits.')->defaultValue('Assets:Bank:Processor')->end()
                        ->scalarNode('sales')->info('The sales, before taxes.')->defaultValue('Income:Sales')->end()
                        ->scalarNode('refunds')->info('The refunds, before taxes; the sales account when null.')->defaultNull()->end()
                        ->scalarNode('fees')->info("The processor's fees.")->defaultValue('Expenses:PaymentFees')->end()
                        ->scalarNode('gift_cards')->info('The gift cards sold, owed until they are spent.')->defaultValue('Liabilities:GiftCards')->end()
                        ->scalarNode('difference')->info('What the deposit and its activity disagree on, to look into.')->defaultValue('Assets:Suspense')->end()
                        ->arrayNode('taxes')
                            ->info('The account of each tax collected, by rate code: a tax without one stops the export.')
                            ->useAttributeAsKey('code')
                            ->scalarPrototype()->end()
                        ->end()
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
        /** @var array{enabled: bool, source: ?string, accounts: array{bank: string, sales: string, refunds: ?string, fees: string, gift_cards: string, difference: string, taxes: array<string, string>}} $config */
        $builder->setParameter('phil_accounting_export.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $accounts = $config['accounts'];
        $chart = [$accounts['bank'], $accounts['sales'], $accounts['fees'], $accounts['gift_cards'], $accounts['difference'], $accounts['taxes'], $accounts['refunds']];
        // An account a format could not write is refused when the container is built.
        ChartOfAccounts::of(...$chart);

        $builder->registerForAutoconfiguration(JournalFormat::class)->addTag(self::FORMAT_TAG);
        $services = $container->services();
        $services->set(PayoutJournal::class);
        $services->set('phil_accounting_export.chart', ChartOfAccounts::class)->factory(ChartOfAccounts::of(...))->args($chart);
        $services->set(CsvJournalFormat::class)->tag(self::FORMAT_TAG);
        $services->set(BeancountJournalFormat::class)->tag(self::FORMAT_TAG);
        $services->set(LedgerJournalFormat::class)->tag(self::FORMAT_TAG);

        if (null === $config['source']) {
            return;
        }

        $services->alias(PayoutSource::class, $config['source']);
        $services->set(AccountingExporter::class)->args([
            new Reference(PayoutSource::class),
            new Reference('phil_accounting_export.chart'),
            new TaggedIteratorArgument(self::FORMAT_TAG),
            new Reference(PayoutJournal::class),
        ])->public();
        $services->set(ExportCommand::class)->args([new Reference(AccountingExporter::class)])->tag('console.command', ['command' => 'phil:accounting:export', 'description' => 'Writes the entries of the payouts of a period']);
    }
}
