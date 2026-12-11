<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Tests\Unit;

use Phil\AccountingExportBundle\Application\AccountingExporter;
use Phil\AccountingExportBundle\Application\Contract\JournalFormat;
use Phil\AccountingExportBundle\Application\Port\PayoutSource;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\Service\PayoutJournal;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Infrastructure\Console\ExportCommand;
use Phil\AccountingExportBundle\Infrastructure\Format\BeancountJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\CsvJournalFormat;
use Phil\AccountingExportBundle\Infrastructure\Format\LedgerJournalFormat;
use Phil\AccountingExportBundle\PhilAccountingExportBundle;
use Phil\AccountingExportBundle\Tests\Fixture\ListedPayouts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilAccountingExportBundle::class)]
final class PhilAccountingExportBundleTest extends TestCase
{
    public function testTheFormatsAndTheDefaultChart(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_accounting_export.enabled'));
        self::assertSame([[]], $container->getDefinition(CsvJournalFormat::class)->getTag('phil_accounting_export.format'));
        self::assertSame([[]], $container->getDefinition(BeancountJournalFormat::class)->getTag('phil_accounting_export.format'));
        self::assertSame([[]], $container->getDefinition(LedgerJournalFormat::class)->getTag('phil_accounting_export.format'));
        self::assertTrue($container->hasDefinition(PayoutJournal::class));
        self::assertSame(['Assets:Bank:Processor', 'Income:Sales', 'Expenses:PaymentFees', 'Liabilities:GiftCards', 'Assets:Suspense', [], null], $container->getDefinition('phil_accounting_export.chart')->getArguments());
        self::assertSame([ChartOfAccounts::class, 'of'], $container->getDefinition('phil_accounting_export.chart')->getFactory());
        self::assertArrayHasKey(JournalFormat::class, $container->getAutoconfiguredInstanceof());
        self::assertTrue($container->getAutoconfiguredInstanceof()[JournalFormat::class]->hasTag('phil_accounting_export.format'));
        self::assertFalse($container->hasDefinition(AccountingExporter::class), 'Nothing to export without a source.');
        self::assertFalse($container->hasDefinition(ExportCommand::class));
    }

    public function testASourceRegistersTheExporterAndItsCommand(): void
    {
        $container = $this->load([[
            'source' => ListedPayouts::class,
            'accounts' => ['bank' => '1010', 'sales' => '4000', 'refunds' => '4010', 'fees' => '5100', 'gift_cards' => '2400', 'difference' => '1999', 'taxes' => ['GST' => '2310', 'QST' => '2320']],
        ]]);

        self::assertSame(['1010', '4000', '5100', '2400', '1999', ['GST' => '2310', 'QST' => '2320'], '4010'], $container->getDefinition('phil_accounting_export.chart')->getArguments());
        self::assertSame(ListedPayouts::class, (string) $container->getAlias(PayoutSource::class));
        self::assertEquals([
            new Reference(PayoutSource::class),
            new Reference('phil_accounting_export.chart'),
            new TaggedIteratorArgument('phil_accounting_export.format'),
            new Reference(PayoutJournal::class),
        ], $container->getDefinition(AccountingExporter::class)->getArguments());
        self::assertTrue($container->getDefinition(AccountingExporter::class)->isPublic());
        self::assertEquals([new Reference(AccountingExporter::class)], $container->getDefinition(ExportCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:accounting:export', 'description' => 'Writes the entries of the payouts of a period']], $container->getDefinition(ExportCommand::class)->getTag('console.command'));
    }

    public function testAnAccountTheFormatsCannotWriteStopsTheBuild(): void
    {
        $this->expectException(InvalidEntry::class);

        $this->load([['accounts' => ['sales' => 'income sales']]]);
    }

    public function testTheBundleCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_accounting_export.enabled'));
        self::assertFalse($container->hasDefinition(CsvJournalFormat::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_accounting_export', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilAccountingExportBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
