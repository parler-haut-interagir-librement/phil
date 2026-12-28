<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ExpenseRepository;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Infrastructure\Console\RepeatCommand;
use Phil\ExpensesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use Phil\ExpensesBundle\Infrastructure\Privacy\ExpensePrivacy;
use Phil\ExpensesBundle\PhilExpensesBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilExpensesBundle::class)]
final class PhilExpensesBundleTest extends TestCase
{
    private const array WITH_DOCTRINE = ['DoctrineBundle' => DoctrineBundle::class];

    private const array MINIMAL = ['currency' => 'CAD', 'policy' => 'Keep your receipts.', 'categories' => ['office' => ['label' => 'Office']]];

    public function testTheAlias(): void
    {
        self::assertSame('phil_expenses', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([self::MINIMAL]);

        self::assertSame(
            [[
                'currency' => 'CAD',
                'policy' => 'Keep your receipts.',
                'categories' => ['office' => ['label' => 'Office', 'account' => null, 'taxes' => [], 'limit' => null]],
                'receipt_required_above' => '0',
                'second_approval_above' => null,
                'taxes' => [],
            ]],
            $container->getDefinition(ExpensePolicy::class)->getArguments(),
        );
        self::assertSame(500, $container->getDefinition(RepeatCommand::class)->getArgument(3));
    }

    public function testWithDoctrineTheServicesAreRegistered(): void
    {
        $container = $this->load([[...self::MINIMAL, 'repeat_batch' => 20, 'mileage' => ['rate' => '0.705'], 'taxes' => ['GST' => '5'], 'categories' => ['meals' => ['label' => 'Meals', 'account' => '5100', 'taxes' => ['GST'], 'limit' => 80]], 'receipt_required_above' => null, 'second_approval_above' => '1000.00']]);

        foreach ([ExpensePolicy::class, Expenses::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertSame(DoctrineExpenseRepository::class, (string) $container->getAlias(ExpenseRepository::class));
        self::assertTrue($container->getAlias(ExpenseRepository::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition(DoctrineExpenseRepository::class)->getArguments());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertEquals(
            [new Reference(ExpenseRepository::class), new Reference(ExpensePolicy::class), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)],
            $container->getDefinition(Expenses::class)->getArguments(),
        );
        self::assertTrue($container->getDefinition(RepeatCommand::class)->hasTag('console.command'));
        self::assertEquals([new Reference(Expenses::class), new Reference('clock'), new Reference('doctrine.orm.entity_manager'), 20], $container->getDefinition(RepeatCommand::class)->getArguments());
        self::assertFalse($container->hasDefinition(ExpensePrivacy::class));

        $policy = $container->get(ExpensePolicy::class);
        self::assertInstanceOf(ExpensePolicy::class, $policy);
        self::assertSame([7050, 'km', 8000, 100000], [$policy->mileage?->hundredthsOfMinor, $policy->mileage?->unit, $policy->category('meals')->limit?->minorUnits, $policy->secondApprovalAbove?->minorUnits]);
        self::assertNull($policy->receiptAbove);
        $arguments = $container->getDefinition(ExpensePolicy::class)->getArgument(0);
        self::assertIsArray($arguments);
        self::assertArrayNotHasKey('repeat_batch', $arguments);
    }

    public function testWithoutDoctrineOnlyThePolicyIsRegistered(): void
    {
        $container = $this->load([self::MINIMAL], []);

        self::assertTrue($container->hasDefinition(ExpensePolicy::class));
        self::assertFalse($container->hasDefinition(Expenses::class));
        self::assertFalse($container->hasDefinition(RepeatCommand::class));
    }

    public function testWithoutKernelBundlesOnlyThePolicyIsRegistered(): void
    {
        $container = new ContainerBuilder();
        $this->extension()->load([self::MINIMAL], $container);

        self::assertFalse($container->hasDefinition(Expenses::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function boundaries(): iterable
    {
        yield 'one at a time' => [['repeat_batch' => 1]];
        yield 'ten thousand at a time' => [['repeat_batch' => 10000]];
        yield 'miles' => [['mileage' => ['rate' => '0.67', 'unit' => 'mi']]];
        yield 'kilometres' => [['mileage' => ['rate' => '0.70', 'unit' => 'km']]];
        yield 'whole amounts' => [['receipt_required_above' => 25, 'second_approval_above' => 1000]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('boundaries')]
    public function testTheBoundariesAreAccepted(array $config): void
    {
        self::assertTrue($this->load([[...self::MINIMAL, ...$config]])->hasDefinition(Expenses::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function beyondTheBoundaries(): iterable
    {
        yield 'no currency' => [['currency' => '']];
        yield 'no policy' => [['policy' => '']];
        yield 'no category' => [['categories' => []]];
        yield 'a category without a label' => [['categories' => ['office' => []]]];
        yield 'an empty tax of a category' => [['categories' => ['office' => ['label' => 'Office', 'taxes' => ['']]]]];
        yield 'an empty tax rate' => [['taxes' => ['GST' => '']]];
        yield 'none at a time' => [['repeat_batch' => 0]];
        yield 'beyond ten thousand at a time' => [['repeat_batch' => 10001]];
        yield 'a mileage without a rate' => [['mileage' => ['unit' => 'km']]];
        yield 'a mileage in metres' => [['mileage' => ['rate' => '0.70', 'unit' => 'm']]];
        yield 'a float' => [['receipt_required_above' => 25.1]];
        yield 'a float as a limit' => [['categories' => ['office' => ['label' => 'Office', 'limit' => 9.99]]]];
        yield 'a float as a rate' => [['mileage' => ['rate' => 0.7]]];
        yield 'a float for a second approval' => [['second_approval_above' => 1000.5]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('beyondTheBoundaries')]
    public function testBeyondTheBoundariesTheConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([[...self::MINIMAL, ...$config]]);
    }

    public function testAFloatIsToldToBeQuoted(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains("25.1 is not a quoted decimal, such as '25.00'.");

        $this->load([[...self::MINIMAL, 'receipt_required_above' => 25.1]]);
    }

    public function testAWrongPolicyFailsWhenTheContainerIsBuilt(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The expense policy is invalid');

        $this->load([[...self::MINIMAL, 'currency' => 'XYZ']], []);
    }

    public function testWithThePrivacyBundleTheClaimsAreExported(): void
    {
        $container = $this->load([self::MINIMAL], [...self::WITH_DOCTRINE, 'PhilPrivacyBundle' => PhilPrivacyBundle::class]);

        self::assertTrue($container->getDefinition(ExpensePrivacy::class)->hasTag('phil_privacy.exporter'));
        self::assertEquals([new Reference(ExpenseRepository::class)], $container->getDefinition(ExpensePrivacy::class)->getArguments());
    }

    public function testDoctrineMapsTheDomainModels(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', self::WITH_DOCTRINE);
        $container->registerExtension($this->doctrine());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        /** @var list<array{orm: array{mappings: array<string, array{type: string, is_bundle: bool, dir: string, prefix: string}>}}> $config */
        $config = $container->getExtensionConfig('doctrine');
        $mapping = $config[0]['orm']['mappings']['PhilExpensesBundle'];

        self::assertSame(['attribute', false, 'Phil\ExpensesBundle\Domain\Model'], [$mapping['type'], $mapping['is_bundle'], $mapping['prefix']]);
        self::assertDirectoryExists($mapping['dir']);
        self::assertStringEndsWith('/src/Domain/Model', $mapping['dir']);
    }

    public function testWithoutDoctrineNothingIsMapped(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        $container->registerExtension($this->doctrine());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = self::WITH_DOCTRINE): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilExpensesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function doctrine(): ExtensionInterface
    {
        return new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        };
    }
}
