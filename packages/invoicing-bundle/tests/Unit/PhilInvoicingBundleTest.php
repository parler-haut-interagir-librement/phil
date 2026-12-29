<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit;

use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\Ddd\Exception\InvalidValue;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Application\Port\InvoiceSender;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\InvoicingBundle\Infrastructure\Commerce\InvoiceDocumentTypes;
use Phil\InvoicingBundle\Infrastructure\Commerce\RegisterInvoiceNumbers;
use Phil\InvoicingBundle\Infrastructure\Console\RemindCommand;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingSchemaListener;
use Phil\InvoicingBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\InvoicingBundle\Infrastructure\Memory\InMemoryInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Memory\SequentialInvoiceNumbers;
use Phil\InvoicingBundle\Infrastructure\Privacy\InvoicingPrivacy;
use Phil\InvoicingBundle\PhilInvoicingBundle;
use Phil\InvoicingBundle\Tests\Fixture\RecordingSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilInvoicingBundle::class)]
final class PhilInvoicingBundleTest extends TestCase
{
    public function testTheDoctrineStoreNumbersThroughTheRegister(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');

        self::assertTrue($container->getParameter('phil_invoicing.enabled'));
        self::assertSame(DbalInvoiceRepository::class, (string) $container->getAlias(InvoiceRepository::class));
        self::assertTrue($container->getAlias(InvoiceRepository::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(DbalInvoiceRepository::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(InvoicingSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(InvoicingSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(['INV-', 8], $container->getDefinition(InvoiceDocumentTypes::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(InvoiceDocumentTypes::class)->getTag(PhilCommerceBundle::DOCUMENT_TYPES_TAG));
        self::assertEquals([new Reference(DocumentRegister::class), new Reference(InvoiceRepository::class)], $container->getDefinition(RegisterInvoiceNumbers::class)->getArguments());
        self::assertSame(RegisterInvoiceNumbers::class, (string) $container->getAlias(InvoiceNumbers::class));
        self::assertEquals([$connection], $container->getDefinition(DbalTransactions::class)->getArguments());
        self::assertSame(DbalTransactions::class, (string) $container->getAlias(InvoiceTransactions::class));
        self::assertFalse($container->hasDefinition(InMemoryInvoiceRepository::class));
    }

    public function testTheDeskAndItsCommand(): void
    {
        $container = $this->load([]);

        self::assertEquals([
            new Reference(InvoiceRepository::class),
            new Reference(InvoiceNumbers::class),
            new Reference(InvoiceTransactions::class),
            new Reference('phil_invoicing.clock'),
            new Reference('phil_invoicing.terms'),
            new Reference('phil_invoicing.reminders'),
            null,
        ], $container->getDefinition(InvoiceDesk::class)->getArguments());
        self::assertTrue($container->getDefinition(InvoiceDesk::class)->isPublic());
        self::assertFalse($container->hasAlias(InvoiceSender::class));
        self::assertSame([30, null, 0], $container->getDefinition('phil_invoicing.terms')->getArguments());
        self::assertSame([[1, 7, 30]], $container->getDefinition('phil_invoicing.reminders')->getArguments());
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_invoicing.clock')->getFactory());
        self::assertSame([PaymentTerms::class, 'of'], $container->getDefinition('phil_invoicing.terms')->getFactory());
        self::assertSame([ReminderPolicy::class, 'of'], $container->getDefinition('phil_invoicing.reminders')->getFactory());
        self::assertEquals([new Reference(InvoiceDesk::class)], $container->getDefinition(RemindCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:invoicing:remind', 'description' => 'Sends each overdue invoice the reminder it is due']], $container->getDefinition(RemindCommand::class)->getTag('console.command'));
    }

    public function testTheInvoicesAreInThePersonalDataOfACustomerInBothStores(): void
    {
        foreach (['doctrine', 'memory'] as $store) {
            $definition = $this->load([['store' => $store]])->getDefinition(InvoicingPrivacy::class);

            self::assertEquals([new Reference(InvoiceRepository::class), new Reference(InvoiceDesk::class)], $definition->getArguments());
            self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $definition->getTags());
        }
    }

    public function testTheMemoryStoreAndTheOtherOptions(): void
    {
        $container = $this->load([[
            'store' => 'memory',
            'number_prefix' => 'F-',
            'number_digits' => 5,
            'terms' => ['net_days' => 45, 'discount_percent' => '2', 'discount_days' => 10],
            'reminder_days' => [3, 10],
            'sender' => RecordingSender::class,
        ]]);

        self::assertSame(InMemoryInvoiceRepository::class, (string) $container->getAlias(InvoiceRepository::class));
        self::assertTrue($container->getAlias(InvoiceRepository::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryInvoiceRepository::class)->getTag('kernel.reset'));
        self::assertSame(['F-', 5], $container->getDefinition(SequentialInvoiceNumbers::class)->getArguments());
        self::assertSame([['method' => 'reset']], $container->getDefinition(SequentialInvoiceNumbers::class)->getTag('kernel.reset'));
        self::assertSame(SequentialInvoiceNumbers::class, (string) $container->getAlias(InvoiceNumbers::class));
        self::assertSame(ImmediateTransactions::class, (string) $container->getAlias(InvoiceTransactions::class));
        self::assertTrue($container->hasDefinition(ImmediateTransactions::class));
        self::assertFalse($container->hasDefinition(DbalInvoiceRepository::class));
        self::assertFalse($container->hasDefinition(InvoiceDocumentTypes::class));
        self::assertSame([45, '2', 10], $container->getDefinition('phil_invoicing.terms')->getArguments());
        self::assertSame([[3, 10]], $container->getDefinition('phil_invoicing.reminders')->getArguments());
        self::assertSame(RecordingSender::class, (string) $container->getAlias(InvoiceSender::class));
        self::assertEquals(new Reference(InvoiceSender::class), $container->getDefinition(InvoiceDesk::class)->getArgument(6));
    }

    public function testTheLimitsOfTheOptions(): void
    {
        $container = $this->load([['store' => 'doctrine', 'number_digits' => 18, 'terms' => ['net_days' => 0]]]);
        self::assertSame(['INV-', 18], $container->getDefinition(InvoiceDocumentTypes::class)->getArguments());
        self::assertSame([0, null, 0], $container->getDefinition('phil_invoicing.terms')->getArguments());
        self::assertSame(['INV-', 1], $this->load([['number_digits' => 1]])->getDefinition(InvoiceDocumentTypes::class)->getArguments());
        self::assertSame([30, '2', 0], $this->load([['terms' => ['discount_percent' => '2', 'discount_days' => 0]]])->getDefinition('phil_invoicing.terms')->getArguments());

        foreach ([['number_digits' => 0], ['number_digits' => 19], ['terms' => ['net_days' => -1]], ['terms' => ['discount_days' => -1]]] as $config) {
            try {
                $this->load([$config]);
                self::fail(json_encode($config).' was taken.');
            } catch (InvalidConfigurationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['connection' => 'billing']]);

        self::assertEquals([new Reference('doctrine.dbal.billing_connection')], $container->getDefinition(DbalInvoiceRepository::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'billing']], $container->getDefinition(InvoicingSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTermsOrDaysTheBundleRefusesStopTheBuild(): void
    {
        try {
            $this->load([['terms' => ['net_days' => 10, 'discount_percent' => '2', 'discount_days' => 10]]]);
            self::fail('A discount period past the due date was taken.');
        } catch (InvalidInvoice $invalidInvoice) {
            self::assertSame('The period of an early payment discount ends before the invoice falls due.', $invalidInvoice->getMessage());
        }

        $this->expectException(InvalidInvoice::class);
        $this->load([['reminder_days' => [7, 1]]]);
    }

    public function testAPrefixTheRegisterRefusesStopsTheBuild(): void
    {
        self::assertTrue($this->load([['store' => 'memory', 'number_prefix' => 'A prefix with spaces']])->hasDefinition(SequentialInvoiceNumbers::class), 'Memory has no register.');

        $this->expectException(InvalidValue::class);
        $this->load([['number_prefix' => 'A prefix with spaces']]);
    }

    public function testTheBundleCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_invoicing.enabled'));
        self::assertFalse($container->hasDefinition(InvoiceDesk::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_invoicing', $this->extension()->getAlias());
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
        $extension = new PhilInvoicingBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
