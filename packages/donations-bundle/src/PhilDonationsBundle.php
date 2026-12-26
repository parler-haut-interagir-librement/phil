<?php

declare(strict_types=1);

namespace Phil\DonationsBundle;

use DateTimeZone;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\DonationsBundle\Application\ConfiguredFunds;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Application\Pledges;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Fund\GoalBasis;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationRefunds;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables;
use Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharges;
use Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServices;
use Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\DonationsBundle\Infrastructure\Doctrine\SchemaListener;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * One-time or monthly donations through phil/commerce-bundle, to funds with funding goals.
 *
 * ```yaml
 * phil_donations:
 *     funds:
 *         general:
 *             title: General fund
 *             currency: CAD
 *             minimum: '5.00'
 *             maximum: '10000.00'
 *             suggested: ['25.00', '50.00', '100.00']
 *             goal: { basis: annual_budget, starting: '1200.00', steps: { budget: '30000.00' } }
 * ```
 *
 * @phpstan-import-type FundConfig from ConfiguredFunds
 *
 * @phpstan-type Config array{enabled: bool, connection: string, tax_category: string, tip_tax_category: string, subscriptions: bool, donors: ?string, emails: array{from: ?string, thank_you: bool, tribute_notice: bool}, tax_receipts: array{enabled: bool, period: 'gift'|'year', funds: list<string>, attach_pdf: bool, charity?: array{name: string, address: list<string>, registration_number: string, issued_in: string, signatory: string, time_zone: string}}, funds: array<array-key, FundConfig>}
 */
final class PhilDonationsBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_donations';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $children
            ->booleanNode('enabled')
                ->info("Registers the bundle's services.")
                ->defaultTrue()
            ->end()
            ->scalarNode('connection')
                ->info('The DBAL connection of the tables of the gifts and pledges.')
                ->cannotBeEmpty()
                ->defaultValue('default')
            ->end()
            ->scalarNode('tax_category')
                ->info('The tax category of a gift, which the tax rate resolver of commerce maps to no tax.')
                ->cannotBeEmpty()
                ->defaultValue('donation')
            ->end()
            ->scalarNode('tip_tax_category')
                ->info('The tax category of a tip to the platform, a sale of a service of its own.')
                ->cannotBeEmpty()
                ->defaultValue('platform_tip')
            ->end();

        $children
            ->booleanNode('subscriptions')
                ->info('Leaves the monthly charges of new pledges to phil/commerce-subscription-bundle, when it is registered.')
                ->defaultTrue()
            ->end()
            ->scalarNode('donors')
                ->info('The service, a DonorDirectory, that knows who made a gift; without it, no thank-you and no tax receipt.')
                ->defaultNull()
            ->end();
        $this->emails($children->arrayNode('emails'));
        $this->taxReceipts($children->arrayNode('tax_receipts'));

        $fund = $children->arrayNode('funds')
            ->info('The funds donors give to, by identifier.')
            ->useAttributeAsKey('id')
            ->arrayPrototype()
                ->children();
        $fund
            ->scalarNode('title')->info('What the fund is, as a donor reads it.')->isRequired()->cannotBeEmpty()->end()
            ->scalarNode('currency')->info('The ISO 4217 code of the one currency of its gifts.')->isRequired()->cannotBeEmpty()->end();
        $fund
            ->scalarNode('minimum')
                ->info('The smallest gift, as a decimal of the currency.')
                ->isRequired()
                ->beforeNormalization()->ifTrue($this->isNumber(...))->then($this->decimal(...))->end()
            ->end()
            ->scalarNode('maximum')
                ->info('The largest gift, as a decimal of the currency.')
                ->isRequired()
                ->beforeNormalization()->ifTrue($this->isNumber(...))->then($this->decimal(...))->end()
            ->end()
            ->arrayNode('suggested')
                ->info('The amounts offered as buttons, rising.')
                ->scalarPrototype()
                    ->beforeNormalization()->ifTrue($this->isNumber(...))->then($this->decimal(...))->end()
                ->end()
            ->end()
            ->booleanNode('monthly')->info('Whether a donor may give every month.')->defaultTrue()->end()
            ->arrayNode('tips')
                ->info('The percentages of the gift suggested as a tip to the platform, after zero; none offers no tip.')
                ->integerPrototype()->end()
            ->end();
        $goal = $fund->arrayNode('goal')
            ->info('What the fund aims to raise.')
            ->canBeUnset()
            ->children()
                ->enumNode('basis')->values(array_map(static fn (GoalBasis $basis): string => $basis->value, GoalBasis::cases()))->defaultValue(GoalBasis::Balance->value)->end();
        $goal
            ->scalarNode('starting')
                ->info('An amount raised elsewhere, counted from the start.')
                ->defaultValue('0')
                ->beforeNormalization()->ifTrue($this->isNumber(...))->then($this->decimal(...))->end()
            ->end()
            ->arrayNode('steps')
                ->info('Each amount to reach, by identifier, from the first goal to the stretch goals.')
                ->isRequired()
                ->requiresAtLeastOneElement()
                ->useAttributeAsKey('id')
                ->scalarPrototype()
                    ->beforeNormalization()->ifTrue($this->isNumber(...))->then($this->decimal(...))->end()
                ->end()
            ->end();
    }

    private function emails(ArrayNodeDefinition $emails): void
    {
        $emails
            ->info('The mails that follow a gift, sent with symfony/mailer from a symfony/messenger worker.')
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('from')->info('Their sender, "Name <address>"; the headers of the Mailer when null.')->defaultNull()->end()
                ->booleanNode('thank_you')->info('Thanks the donor of each gift, with the goal of the fund recalled.')->defaultTrue()->end()
                ->booleanNode('tribute_notice')->info("Tells the person the donor names of a gift made in someone's name.")->defaultTrue()->end()
            ->end();
    }

    private function taxReceipts(ArrayNodeDefinition $receipts): void
    {
        $receipts
            ->info('The official tax receipts of a registered charity, through phil/receipt-email.')
            ->canBeEnabled()
            ->validate()
                ->ifTrue(static fn (mixed $receipts): bool => \is_array($receipts) && true === $receipts['enabled'] && !isset($receipts['charity']))
                ->thenInvalid('The tax receipts name the charity that issues them: give "charity".')
            ->end()
            ->children()
                ->enumNode('period')
                    ->info('One receipt for each gift as it comes, or one for the gifts of a year, asked for by phil:donations:tax-receipts.')
                    ->values(['gift', 'year'])
                    ->defaultValue('gift')
                ->end()
                ->arrayNode('funds')
                    ->info('The funds whose gifts have a receipt; all of them when empty.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->booleanNode('attach_pdf')->info('Attaches the PDF of the receipt to its mail.')->defaultFalse()->end()
                ->arrayNode('charity')
                    ->info('The charity, as the tax authority has it on file.')
                    ->children()
                        ->scalarNode('name')->isRequired()->cannotBeEmpty()->end()
                        ->arrayNode('address')
                            ->info('The lines of its address.')
                            ->isRequired()
                            ->requiresAtLeastOneElement()
                            ->scalarPrototype()->cannotBeEmpty()->end()
                        ->end()
                        ->scalarNode('registration_number')
                            ->info('Its registration number, as "123456789 RR 0001".')
                            ->isRequired()
                            ->validate()
                                ->ifTrue(static fn (mixed $number): bool => !\is_string($number) || 1 !== preg_match('/^\d{9} ?RR ?\d{4}$/D', $number))
                                ->thenInvalid('A registration number is nine digits, "RR" and four digits; %s is not.')
                            ->end()
                        ->end()
                        ->scalarNode('issued_in')->info('The city, town or municipality where the receipts are issued.')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('signatory')->info('Who signs the receipts for the charity.')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('time_zone')
                            ->info('The time zone the day and the year of a gift are read in.')
                            ->isRequired()
                            ->validate()
                                ->ifTrue(static fn (mixed $zone): bool => !\in_array($zone, DateTimeZone::listIdentifiers(), true))
                                ->thenInvalid('%s is not a time zone, such as "America/Toronto".')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        // Priority 1: before the MessengerPass of symfony/messenger, which wires the handlers this pass may remove.
        $container->addCompilerPass(new OptionalServicesPass(), priority: 1);
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_donations.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $funds = array_map(static fn (array $fund): array => $fund + ['goal' => null], $config['funds']);
        // Read now, so that a fund the configuration gets wrong stops the container from building.
        new ConfiguredFunds($funds);
        $unknown = [] === $funds ? [] : array_diff($config['tax_receipts']['funds'], array_keys($funds));

        if ($config['tax_receipts']['enabled'] && [] !== $unknown) {
            throw new LogicException(\sprintf('The tax receipts of phil_donations name funds that are not configured: %s.', implode(', ', $unknown)));
        }

        $connection = new Reference('doctrine.dbal.'.$config['connection'].'_connection');
        $builder->register(ConfiguredFunds::class, ConfiguredFunds::class)->setArguments([$funds]);
        $builder->setAlias(FundRepository::class, ConfiguredFunds::class);
        $builder->register(DbalDonations::class, DbalDonations::class)->setArguments([$connection]);
        $builder->setAlias(DonationRepository::class, DbalDonations::class);
        $builder->register(DbalPledges::class, DbalPledges::class)->setArguments([$connection]);
        $builder->setAlias(PledgeRepository::class, DbalPledges::class);
        $builder->register(Goals::class, Goals::class)
            ->setArguments([new Reference(FundRepository::class), new Reference(DonationRepository::class), new Reference(PledgeRepository::class)])
            ->setPublic(true);
        $builder->register(Pledges::class, Pledges::class)
            ->setArguments([new Reference(PledgeRepository::class), $this->optional(PledgeBilling::class)])
            ->setPublic(true);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $builder->register(SchemaListener::class, SchemaListener::class)
                ->setArguments([$connection])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];
        $bundles = \is_array($bundles) ? $bundles : [];

        if (\array_key_exists('PhilCommerceBundle', $bundles)) {
            $this->commerce($builder, $config);

            if (\array_key_exists('PhilCommerceSubscriptionBundle', $bundles)) {
                OptionalServices::subscriptions($builder, $config['tax_category'], $config['subscriptions']);
            }
        }

        if (\array_key_exists('PhilPrivacyBundle', $bundles)) {
            OptionalServices::privacy($builder);
        }

        OptionalServices::followUps($builder, $config['donors'], $config['emails'], $config['tax_receipts']);
    }

    /**
     * What a gift is to commerce, and the listeners that record the gifts paid and refunded.
     *
     * @param Config $config
     */
    private function commerce(ContainerBuilder $builder, array $config): void
    {
        $builder->register(DonationSellables::class, DonationSellables::class)
            ->setArguments([
                new Reference(FundRepository::class),
                new Reference(PledgeRepository::class),
                $config['tax_category'],
                $config['tip_tax_category'],
                new Reference('translator'),
            ])
            ->addTag('phil_commerce.sellable_resolver')
            ->addTag('phil_commerce.sellable_options');
        $builder->register(DonationPurchases::class, DonationPurchases::class)
            ->setArguments([
                new Reference(OrderRepository::class),
                new Reference(DonationRepository::class),
                new Reference(PledgeRepository::class),
                $this->optional('event_dispatcher'),
                $this->optional(PledgeBilling::class),
                $this->optional(PledgeCharges::class),
            ])
            ->addTag('kernel.event_listener', ['event' => OrderPurchased::class, 'method' => '__invoke']);
        $builder->register(DonationRefunds::class, DonationRefunds::class)
            ->setArguments([
                new Reference(DonationRepository::class),
                new Reference(OrderRepository::class),
                new Reference(PaymentRepository::class),
                new Reference(RefundRepository::class),
                $this->optional('event_dispatcher'),
            ])
            ->addTag('kernel.event_listener', ['event' => OrderRefunded::class, 'method' => '__invoke']);
    }

    private function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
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
