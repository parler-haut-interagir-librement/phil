<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle;

use Override;
use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Application\Port\InvoiceSender;
use Phil\InvoicingBundle\Application\Port\InvoiceTransactions;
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
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Invoices and their payments, outside the cart: invoices issued under a series of the document register of
 * phil/commerce-bundle, due dates and early payment discounts, partial payments, voids, and reminders of the overdue.
 *
 * ```yaml
 * phil_invoicing:
 *     terms: { net_days: 30, discount_percent: '2', discount_days: 10 }
 *     sender: App\Invoicing\MailedInvoices
 * ```
 */
final class PhilInvoicingBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_invoicing';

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
                    ->info('Where invoices are kept and numbered: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the table, the one of the entity manager of phil/commerce-bundle.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('number_prefix')
                    ->info('Printed before each invoice number; distinct from the prefixes of the other document types.')
                    ->defaultValue('INV-')
                ->end()
                ->integerNode('number_digits')
                    ->info('The sequence of an invoice number is padded with zeros to this many digits.')
                    ->min(1)
                    ->max(18)
                    ->defaultValue(8)
                ->end()
                ->arrayNode('terms')
                    ->info('The terms of an invoice issued without its own.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('net_days')
                            ->info('The days from the issue to the due date.')
                            ->min(0)
                            ->max(PaymentTerms::MAX_DAYS)
                            ->defaultValue(30)
                        ->end()
                        ->scalarNode('discount_percent')
                            ->info('The early payment discount as a decimal percentage, "2" for 2 %; none when null.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('discount_days')
                            ->info('The days from the issue during which the discount is earned, fewer than net_days.')
                            ->min(0)
                            ->defaultValue(0)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('reminder_days')
                    ->info('The days past the due date on which an overdue invoice is reminded of, one reminder each.')
                    ->integerPrototype()->end()
                    ->defaultValue(ReminderPolicy::DEFAULT_DAYS)
                ->end()
                ->scalarNode('sender')
                    ->info('The service, an InvoiceSender, that sends invoices and reminders; none sends until it is named.')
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
        /** @var array{enabled: bool, store: string, connection: string, number_prefix: string, number_digits: int, terms: array{net_days: int, discount_percent: ?string, discount_days: int}, reminder_days: list<int>, sender: ?string} $config */
        $builder->setParameter('phil_invoicing.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        // Refused when the container is built rather than at the first invoice.
        $terms = [$config['terms']['net_days'], $config['terms']['discount_percent'], $config['terms']['discount_days']];
        PaymentTerms::of(...$terms);
        ReminderPolicy::of($config['reminder_days']);

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryInvoiceRepository::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(InvoiceRepository::class, InMemoryInvoiceRepository::class)->public();
            $services->set(SequentialInvoiceNumbers::class)->args([$config['number_prefix'], $config['number_digits']])->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(InvoiceNumbers::class, SequentialInvoiceNumbers::class);
            $services->set(ImmediateTransactions::class);
            $services->alias(InvoiceTransactions::class, ImmediateTransactions::class);
        } else {
            // A prefix or a count of digits the register would refuse is refused now.
            iterator_to_array(new InvoiceDocumentTypes($config['number_prefix'], $config['number_digits'])->documentTypes());
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalInvoiceRepository::class)->args([$connection]);
            $services->alias(InvoiceRepository::class, DbalInvoiceRepository::class)->public();
            $services->set(InvoicingSchemaListener::class)->args([$connection])->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            $services->set(InvoiceDocumentTypes::class)->args([$config['number_prefix'], $config['number_digits']])->tag(PhilCommerceBundle::DOCUMENT_TYPES_TAG);
            $services->set(RegisterInvoiceNumbers::class)->args([new Reference(DocumentRegister::class), new Reference(InvoiceRepository::class)]);
            $services->alias(InvoiceNumbers::class, RegisterInvoiceNumbers::class);
            $services->set(DbalTransactions::class)->args([$connection]);
            $services->alias(InvoiceTransactions::class, DbalTransactions::class);
        }

        if (null !== $config['sender']) {
            $services->alias(InvoiceSender::class, $config['sender']);
        }

        $services->set('phil_invoicing.clock', Clock::class)->factory(Clock::get(...));
        $services->set('phil_invoicing.terms', PaymentTerms::class)->factory(PaymentTerms::of(...))->args($terms);
        $services->set('phil_invoicing.reminders', ReminderPolicy::class)->factory(ReminderPolicy::of(...))->args([$config['reminder_days']]);
        $services->set(InvoiceDesk::class)->args([
            new Reference(InvoiceRepository::class),
            new Reference(InvoiceNumbers::class),
            new Reference(InvoiceTransactions::class),
            new Reference('phil_invoicing.clock'),
            new Reference('phil_invoicing.terms'),
            new Reference('phil_invoicing.reminders'),
            null === $config['sender'] ? null : new Reference(InvoiceSender::class),
        ])->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(InvoicingPrivacy::class)
                ->args([new Reference(InvoiceRepository::class), new Reference(InvoiceDesk::class)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }

        $services->set(RemindCommand::class)->args([new Reference(InvoiceDesk::class)])->tag('console.command', ['command' => 'phil:invoicing:remind', 'description' => 'Sends each overdue invoice the reminder it is due']);
    }
}
