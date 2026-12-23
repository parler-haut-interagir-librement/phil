<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit;

use Doctrine\DBAL\DriverManager;
use Phil\SecretSantaBundle\Application\GiftExchanges;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exception\NotAvailable;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\DbalExchanges;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\SecretSantaBundle\Infrastructure\InMemory\InMemoryExchanges;
use Phil\SecretSantaBundle\Infrastructure\Privacy\SecretSantaPrivacy;
use Phil\SecretSantaBundle\PhilSecretSantaBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilSecretSantaBundle::class)]
final class PhilSecretSantaBundleTest extends TestCase
{
    public function testTheMemoryStoreRunsAnExchange(): void
    {
        $container = $this->load([['store' => 'memory', 'secret' => str_repeat('s', 32), 'max_questions_per_giver' => 1]]);
        self::assertSame(InMemoryExchanges::class, (string) $container->getAlias(ExchangeRepository::class));
        $container->compile(true);
        $exchanges = $container->get(GiftExchanges::class);
        self::assertInstanceOf(GiftExchanges::class, $exchanges);

        $exchanges->open('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson);
        $exchanges->draw('noel', 'olivia');
        $exchanges->ask('noel', 'ana', 'Q?');

        self::assertSame('ben', $exchanges->receiverOf('noel', 'ana'));
        self::assertTrue($container->getParameter('phil_secret_santa.enabled'));

        $this->expectExceptionObject(NotAvailable::tooManyQuestions(1));

        $exchanges->ask('noel', 'ana', 'Again?');
    }

    public function testTheDoctrineStoreReadsItsConnection(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'santa']]);

        self::assertSame(DbalExchanges::class, (string) $container->getAlias(ExchangeRepository::class));
        self::assertEquals(new Reference('doctrine.dbal.santa_connection'), $container->getDefinition(DbalExchanges::class)->getArgument(0));
        self::assertEquals(new Reference('doctrine.dbal.santa_connection'), $container->getDefinition(SchemaListener::class)->getArgument(0));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'santa']], $container->getDefinition(SchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('%kernel.secret%', $container->getDefinition('phil_secret_santa.sealer')->getArgument(0));
        self::assertSame(20, $container->getDefinition(GiftExchanges::class)->getArgument(4));
        self::assertTrue($container->getDefinition(GiftExchanges::class)->isPublic());
    }

    public function testTheDoctrineStoreWorksOnTheDefaultConnection(): void
    {
        $container = $this->load([['secret' => str_repeat('s', 32)]]);
        self::assertEquals(new Reference('doctrine.dbal.default_connection'), $container->getDefinition(DbalExchanges::class)->getArgument(0));
        $container->set('doctrine.dbal.default_connection', DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $container->compile(true);

        self::assertInstanceOf(GiftExchanges::class, $container->get(GiftExchanges::class));
    }

    public function testThePrivacyRequestsReachTheExchanges(): void
    {
        $privacy = $this->load([['store' => 'memory']])->getDefinition(SecretSantaPrivacy::class);

        self::assertSame([[]], $privacy->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $privacy->getTag('phil_privacy.eraser'));
        self::assertEquals([new Reference(GiftExchanges::class)], $privacy->getArguments());
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_secret_santa.enabled'));
        self::assertFalse($container->has(GiftExchanges::class));
    }

    public function testAGiverMayAskAtLeastOneQuestion(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['max_questions_per_giver' => 0]]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_secret_santa', $this->extension()->getAlias());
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
        $extension = new PhilSecretSantaBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
