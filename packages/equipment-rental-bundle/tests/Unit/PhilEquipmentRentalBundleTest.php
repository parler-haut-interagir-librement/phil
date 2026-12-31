<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use LogicException;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Memory\InMemoryRentals;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalPass;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalServices;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CounterController;
use Phil\EquipmentRentalBundle\PhilEquipmentRentalBundle;
use Phil\StockroomBundle\Infrastructure\DependencyInjection\StockroomServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(PhilEquipmentRentalBundle::class)]
#[CoversClass(RentalServices::class)]
#[CoversClass(RentalPass::class)]
final class PhilEquipmentRentalBundleTest extends TestCase
{
    public function testTheStoresAreOnTheConnectionOfTheStockroom(): void
    {
        $container = $this->container();
        $container->setParameter(StockroomServices::CONNECTION, 'doctrine.dbal.default_connection');
        new RentalPass()->process($container);

        self::assertSame(DbalRentals::class, (string) $container->getAlias(Rentals::class));
        self::assertTrue($container->hasDefinition(HolderErasure::class));
        self::assertFalse($container->hasDefinition(CounterController::class), 'no page without Twig');
    }

    public function testTheStoresAreInMemoryWithThoseOfTheStockroom(): void
    {
        $container = $this->container();
        $container->setParameter(StockroomServices::CONNECTION, null);
        new RentalPass()->process($container);

        self::assertSame(InMemoryRentals::class, (string) $container->getAlias(Rentals::class));
        self::assertFalse($container->hasDefinition(HolderErasure::class));
    }

    public function testTheStockroomIsNeeded(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('register PhilStockroomBundle');
        new RentalPass()->process($this->container());
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testAConfigurationOutOfBoundsIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->container($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refused(): iterable
    {
        yield 'a prefix' => [['table_prefix' => 'Rental-']];
        yield 'a time zone' => [['timezone' => 'Montréal']];
        yield 'a step that does not divide the day' => [['step' => 50]];
        yield 'a step too short' => [['step' => 15]];
        yield 'a hold' => [['hold_minutes' => 0]];
        yield 'a hold of more than a week' => [['hold_minutes' => 10_081]];
        yield 'a retention shorter than the library takes' => [['keep_days' => 29]];
        yield 'a retention of more than a century' => [['keep_days' => 36_501]];
        yield 'a page of no line' => [['pages' => ['per_page' => 0]]];
        yield 'a page too long' => [['pages' => ['per_page' => 101]]];
        yield 'a prefix that is not a text' => [['table_prefix' => 7]];
        yield 'a time zone that is not a text' => [['timezone' => 7]];
        yield 'a way to count the days' => [['day_count' => 'weeks']];
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function accepted(): iterable
    {
        yield 'the shortest' => [['hold_minutes' => 1, 'step' => 30, 'keep_days' => 30, 'pages' => ['per_page' => 1]]];
        yield 'the longest' => [['hold_minutes' => 10_080, 'step' => 1440, 'keep_days' => 36_500, 'pages' => ['per_page' => 100]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('accepted')]
    public function testAConfigurationAtTheBoundsIsAccepted(array $config): void
    {
        self::assertSame([$config['hold_minutes'], $config['step']], \array_slice($this->container($config)->getDefinition(RentalShop::class)->getArguments(), 3, 2));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = new PhilEquipmentRentalBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
