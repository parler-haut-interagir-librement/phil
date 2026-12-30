<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Mapping;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use LogicException;
use Override;
use Phil\DddBundle\Infrastructure\DependencyInjection\ContextMappings;
use Phil\DddBundle\Infrastructure\DependencyInjection\ContextPlacement;
use Phil\DddBundle\PhilDddBundle;
use Phil\DddBundle\Tests\Functional\FunctionalTestCase;
use Phil\DddBundle\Tests\Functional\Mapping\App\MappingKernel;
use Phil\DddBundle\Tests\Functional\Mapping\App\src\Billing\Domain\Model\Invoice;
use Phil\DddBundle\Tests\Functional\Mapping\App\src\Legacy\Stamp;
use Phil\DddBundle\Tests\Functional\Mapping\App\src\Ordering\Domain\Model\Order;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * What Doctrine maps, read from a real entity manager: the domains of the contexts without a line of `mappings`, and
 * what the application configures over them.
 */
#[CoversClass(PhilDddBundle::class)]
#[CoversClass(ContextMappings::class)]
#[CoversClass(ContextPlacement::class)]
final class ContextMappingsTest extends KernelTestCase
{
    private const string SOURCE = __DIR__.'/App/src';

    private const string NAMESPACE = 'Phil\DddBundle\Tests\Functional\Mapping\App\src';

    private ?string $copy = null;

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (null !== $this->copy) {
            new Filesystem()->remove($this->copy);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<class-string>}>
     */
    public static function applications(): iterable
    {
        $legacy = ['type' => 'attribute', 'is_bundle' => false, 'dir' => self::SOURCE.'/Legacy', 'prefix' => self::NAMESPACE.'\Legacy'];

        // `Stamp` is in no domain: DoctrineBundle still discovers it, as it does without the bundle.
        yield 'without a mapping' => [[], [Invoice::class, Stamp::class, Order::class]];
        yield 'which maps its own entities' => [['mappings' => ['Legacy' => $legacy]], [Invoice::class, Stamp::class, Order::class]];
        yield 'which keeps a context out' => [['mappings' => ['Billing' => false, 'Legacy' => $legacy]], [Stamp::class, Order::class]];
        yield 'which names its entity manager' => [['default_entity_manager' => 'main', 'entity_managers' => ['main' => ['mappings' => ['Legacy' => $legacy]]]], [Invoice::class, Stamp::class, Order::class]];
    }

    /**
     * @param array<string, mixed> $orm
     * @param list<class-string>   $mapped
     */
    #[DataProvider('applications')]
    public function testAnApplicationHasTheDomainsOfItsContextsMapped(array $orm, array $mapped): void
    {
        self::bootKernel(['orm' => $orm]);

        self::assertEqualsCanonicalizing($mapped, $this->mapped());
    }

    public function testSwitchedOffOnlyTheEntitiesDoctrineDiscoversAreMapped(): void
    {
        self::bootKernel(['options' => ['context_mappings' => false]]);

        self::assertSame([Stamp::class], $this->mapped());
    }

    /**
     * In debug, the second kernel finds the container of the first in the cache.
     */
    public function testADomainThatAppearsRebuildsTheContainer(): void
    {
        $this->copy = sys_get_temp_dir().'/phil-ddd-bundle-test/'.bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->mirror(__DIR__.'/App/config', $this->copy.'/config');
        $filesystem->mkdir($this->copy.'/src/Ordering');
        self::bootKernel(['directory' => $this->copy]);
        self::assertSame([Stamp::class], $this->mapped());
        self::ensureKernelShutdown();

        $filesystem->mirror(self::SOURCE.'/Ordering/Domain', $this->copy.'/src/Ordering/Domain');
        self::bootKernel(['directory' => $this->copy]);

        self::assertSame([$this->copy.'/src/Ordering/Domain'], $this->mappedDirectories());
    }

    public function testTheBuildStopsOnAnEntityOutOfTheDomains(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(' - src/Legacy/Stamp.php: expected in Legacy/Domain/');

        self::bootKernel(['options' => ['context_placement' => true]]);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        $orm = $options['orm'] ?? [];
        $configuration = $options['options'] ?? [];
        $directory = $options['directory'] ?? __DIR__.'/App';
        self::assertIsArray($orm);
        self::assertIsArray($configuration);
        self::assertIsString($directory);

        /**
         * @var array<string, mixed> $orm
         * @var array<string, mixed> $configuration
         */
        return new MappingKernel($orm, $configuration, $directory);
    }

    private function entityManager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    /**
     * @return list<string>
     */
    private function mapped(): array
    {
        return array_map(static fn (object $metadata): string => $metadata->name, $this->entityManager()->getMetadataFactory()->getAllMetadata());
    }

    /**
     * @return list<string>
     */
    private function mappedDirectories(): array
    {
        $driver = self::getContainer()->get('doctrine.orm.default_attribute_metadata_driver');
        self::assertInstanceOf(AttributeDriver::class, $driver);

        return array_map(static fn (string $path): string => str_replace((string) realpath(sys_get_temp_dir()), rtrim(sys_get_temp_dir(), '/'), $path), array_values($driver->getPaths()));
    }
}
