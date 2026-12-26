<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit;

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
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationRefunds;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\DonationsBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\DonationsBundle\PhilDonationsBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilDonationsBundle::class)]
final class PhilDonationsBundleTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_donations.enabled'));
        self::assertSame([[]], [$container->getDefinition(ConfiguredFunds::class)->getArgument(0)]);
        self::assertSame(ConfiguredFunds::class, (string) $container->getAlias(FundRepository::class));
        self::assertSame(DbalDonations::class, (string) $container->getAlias(DonationRepository::class));
        self::assertSame(DbalPledges::class, (string) $container->getAlias(PledgeRepository::class));
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalDonations::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalPledges::class)->getArguments());
        self::assertEquals([new Reference(FundRepository::class), new Reference(DonationRepository::class), new Reference(PledgeRepository::class)], $container->getDefinition(Goals::class)->getArguments());
        self::assertTrue($container->getDefinition(Goals::class)->isPublic());
        self::assertEquals([new Reference(PledgeRepository::class), new Reference(PledgeBilling::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(Pledges::class)->getArguments());
        self::assertTrue($container->getDefinition(Pledges::class)->isPublic());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(SchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(SchemaListener::class)->getArguments());
        self::assertFalse($container->hasDefinition(DonationSellables::class));
        self::assertFalse($container->hasDefinition(DonationPurchases::class));
        self::assertFalse($container->hasDefinition(DonationRefunds::class));
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['connection' => 'gifts']]);

        self::assertEquals([new Reference('doctrine.dbal.gifts_connection')], $container->getDefinition(DbalDonations::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'gifts']], $container->getDefinition(SchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheCommerceIntegration(): void
    {
        $container = $this->load([['tax_category' => 'gift', 'tip_tax_category' => 'service']], ['PhilCommerceBundle' => 'x']);

        $sellables = $container->getDefinition(DonationSellables::class);
        self::assertEquals(new Reference(FundRepository::class), $sellables->getArgument(0));
        self::assertEquals(new Reference(PledgeRepository::class), $sellables->getArgument(1));
        self::assertSame('gift', $sellables->getArgument(2));
        self::assertSame('service', $sellables->getArgument(3));
        self::assertEquals(new Reference('translator'), $sellables->getArgument(4));
        self::assertTrue($sellables->hasTag('phil_commerce.sellable_resolver'));
        self::assertTrue($sellables->hasTag('phil_commerce.sellable_options'));

        $purchases = $container->getDefinition(DonationPurchases::class);
        self::assertEquals(new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), $purchases->getArgument(3));
        self::assertEquals(new Reference(DonationRepository::class), $purchases->getArgument(1));
        self::assertEquals(new Reference(PledgeRepository::class), $purchases->getArgument(2));
        self::assertSame([['event' => OrderPurchased::class, 'method' => '__invoke']], $purchases->getTag('kernel.event_listener'));

        $refunds = $container->getDefinition(DonationRefunds::class);
        self::assertEquals([new Reference(DonationRepository::class), new Reference(OrderRepository::class), new Reference(PaymentRepository::class), new Reference(RefundRepository::class), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $refunds->getArguments());
        self::assertSame([['event' => OrderRefunded::class, 'method' => '__invoke']], $refunds->getTag('kernel.event_listener'));
    }

    public function testTheDefaultTaxCategories(): void
    {
        $sellables = $this->load([], ['PhilCommerceBundle' => 'x'])->getDefinition(DonationSellables::class);

        self::assertSame('donation', $sellables->getArgument(2));
        self::assertSame('platform_tip', $sellables->getArgument(3));
    }

    public function testTheFundsOfTheConfiguration(): void
    {
        $container = $this->load([['funds' => [
            'general' => [
                'title' => 'General fund',
                'currency' => 'CAD',
                'minimum' => 5,
                'maximum' => 10000.5,
                'suggested' => [25, '50.00'],
                'tips' => [5, 10],
                'goal' => ['basis' => 'annual_budget', 'starting' => 1200, 'steps' => ['budget' => 30000, 'stretch' => '45000.00']],
            ],
            'drive' => ['title' => 'Drive', 'currency' => 'CAD', 'minimum' => '1', 'maximum' => '100', 'monthly' => false],
        ]]]);

        self::assertSame([
            'general' => [
                'title' => 'General fund',
                'currency' => 'CAD',
                'minimum' => '5',
                'maximum' => '10000.5',
                'suggested' => ['25', '50.00'],
                'tips' => [5, 10],
                'goal' => ['basis' => 'annual_budget', 'starting' => '1200', 'steps' => ['budget' => '30000', 'stretch' => '45000.00']],
                'monthly' => true,
            ],
            'drive' => ['title' => 'Drive', 'currency' => 'CAD', 'minimum' => '1', 'maximum' => '100', 'monthly' => false, 'suggested' => [], 'tips' => [], 'goal' => null],
        ], $container->getDefinition(ConfiguredFunds::class)->getArgument(0));
    }

    public function testAGoalStartsAtZeroAndMeasuresABalanceByDefault(): void
    {
        $funds = $this->load([['funds' => ['general' => ['title' => 'G', 'currency' => 'CAD', 'minimum' => '1', 'maximum' => '100', 'goal' => ['steps' => ['a' => '10']]]]]])
            ->getDefinition(ConfiguredFunds::class)->getArgument(0);

        self::assertIsArray($funds);
        self::assertIsArray($funds['general'] ?? null);
        self::assertEquals(['basis' => 'balance', 'starting' => '0', 'steps' => ['a' => '10']], $funds['general']['goal'] ?? null);
    }

    public function testAFundTheConfigurationGetsWrongStopsTheContainer(): void
    {
        $this->expectException(DonationRefused::class);

        $this->load([['funds' => ['general' => ['title' => 'G', 'currency' => 'CAD', 'minimum' => '10', 'maximum' => '1']]]]);
    }

    public function testAGoalWithoutStepsIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['funds' => ['general' => ['title' => 'G', 'currency' => 'CAD', 'minimum' => '1', 'maximum' => '10', 'goal' => ['steps' => []]]]]]);
    }

    public function testAnUnknownBasisIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['funds' => ['general' => ['title' => 'G', 'currency' => 'CAD', 'minimum' => '1', 'maximum' => '10', 'goal' => ['basis' => 'weekly', 'steps' => ['a' => '5']]]]]]);
    }

    public function testDisabled(): void
    {
        $container = $this->load([['enabled' => false]], ['PhilCommerceBundle' => 'x']);

        self::assertFalse($container->getParameter('phil_donations.enabled'));
        self::assertFalse($container->hasDefinition(ConfiguredFunds::class));
        self::assertFalse($container->hasDefinition(DonationSellables::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_donations', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }

        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilDonationsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
