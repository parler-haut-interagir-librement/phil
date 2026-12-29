<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use LogicException;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardBatchRepository;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender;
use Phil\CommerceStoredValueBundle\Application\Contract\StoreCreditRecords;
use Phil\CommerceStoredValueBundle\Application\Contract\StoredValueLedger;
use Phil\CommerceStoredValueBundle\Application\GiftCardBatches;
use Phil\CommerceStoredValueBundle\Application\GiftCardCodes;
use Phil\CommerceStoredValueBundle\Application\GiftCards;
use Phil\CommerceStoredValueBundle\Application\GiftCardSellables;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\CommerceStoredValueBundle\Application\StoredValueGateway;
use Phil\CommerceStoredValueBundle\Application\StoredValueLiability;
use Phil\CommerceStoredValueBundle\Application\StoredValuePayments;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeSeal;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeUnsealer;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\MailerGiftCardCodeSender;
use Phil\CommerceStoredValueBundle\Infrastructure\Privacy\StoreCreditPrivacy;
use Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\MailerInterface;

#[CoversClass(PhilCommerceStoredValueBundle::class)]
final class PhilCommerceStoredValueBundleTest extends TestCase
{
    public function testItWiresStoredValue(): void
    {
        $container = $this->load([]);

        self::assertSame('phil_commerce_stored_value', $this->extension()->getAlias());

        foreach ([GiftCards::class, GiftCardBatches::class, StoreCredits::class, StoredValuePayments::class, StoredValueLiability::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
            self::assertTrue($container->getDefinition($service)->isAutowired(), $service);
        }

        $gateway = $container->getDefinition(StoredValueGateway::class);
        self::assertTrue($gateway->isAutowired());
        self::assertSame([[]], $gateway->getTag('phil_commerce.payment_gateway'));
    }

    public function testTheGiftCardDefaults(): void
    {
        $sellables = $this->load([])->getDefinition(GiftCardSellables::class);

        self::assertSame(['Gift card', 'exempt', 100_000], $sellables->getArguments());
        self::assertSame([[]], $sellables->getTag('phil_commerce.sellable_resolver'));
    }

    public function testTheGiftCardIsConfigured(): void
    {
        $sellables = $this->load(['gift_card' => ['label' => 'Carte-cadeau', 'tax_category' => 'zero', 'max_value' => 1]])->getDefinition(GiftCardSellables::class);

        self::assertSame(['Carte-cadeau', 'zero', 1], $sellables->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'an empty label' => [['gift_card' => ['label' => '']]];
        yield 'an empty tax category' => [['gift_card' => ['tax_category' => '']]];
        yield 'no value' => [['gift_card' => ['max_value' => 0]]];
        yield 'codes mailed from nowhere' => [['code_mail' => ['shop' => 'Gnome']]];
        yield 'codes mailed from an empty address' => [['code_mail' => ['from' => ' ', 'shop' => 'Gnome']]];
        yield 'codes mailed for no shop' => [['code_mail' => ['from' => 'shop@example.com']]];
        yield 'codes mailed for an empty shop' => [['code_mail' => ['from' => 'shop@example.com', 'shop' => ' ']]];
        yield 'codes sealed with an empty secret' => [['code_mail' => ['from' => 'shop@example.com', 'shop' => 'Gnome', 'secret' => '']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load($config);
    }

    public function testWithDoctrineEverythingIsStored(): void
    {
        $container = $this->load([]);

        foreach ([InstrumentRepository::class, StoredValueLedger::class, GiftCardBatchRepository::class] as $port) {
            self::assertSame(DoctrineStoredValueRepository::class, (string) $container->getAlias($port));
            self::assertTrue($container->getAlias($port)->isPublic());
        }

        $argument = $container->getDefinition(DoctrineStoredValueRepository::class)->getArgument(0);
        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame('doctrine.orm.entity_manager', (string) $argument);
    }

    public function testTheStoreCreditIsPartOfThePrivacyRequests(): void
    {
        $container = $this->load([]);
        $privacy = $container->getDefinition(StoreCreditPrivacy::class);

        self::assertTrue($privacy->isAutowired());
        self::assertSame([[]], $privacy->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $privacy->getTag('phil_privacy.eraser'));
        self::assertSame(DoctrineStoredValueRepository::class, (string) $container->getAlias(StoreCreditRecords::class));
    }

    public function testCodesAreMailedOnlyWhenEnabled(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->hasDefinition(MailerGiftCardCodeSender::class));
        self::assertFalse($container->hasDefinition(GiftCardCodes::class));
        self::assertFalse($container->hasAlias(GiftCardCodeSender::class));
        self::assertFalse($this->load(['code_mail' => ['enabled' => false, 'from' => 'shop@example.com', 'shop' => 'Gnome']])->hasDefinition(GiftCardCodes::class));
    }

    /**
     * Enabled, the codes are mailed through Symfony Mailer, with Doctrine or without.
     */
    public function testCodesAreMailedFromTheShop(): void
    {
        foreach ([['DoctrineBundle' => DoctrineBundle::class], []] as $bundles) {
            $container = $this->load(['code_mail' => ['from' => 'shop@example.com', 'from_name' => 'Gnome', 'shop' => 'Le Gnome']], $bundles);
            $sender = $container->getDefinition(MailerGiftCardCodeSender::class);
            [$mailer, $seal] = $sender->getArguments();

            self::assertInstanceOf(Reference::class, $mailer);
            self::assertSame(MailerInterface::class, (string) $mailer);
            self::assertInstanceOf(Reference::class, $seal);
            self::assertSame(GiftCardCodeSeal::class, (string) $seal);
            self::assertSame(['shop@example.com', 'Le Gnome', 'Gnome'], \array_slice($sender->getArguments(), 2));
            self::assertSame(MailerGiftCardCodeSender::class, (string) $container->getAlias(GiftCardCodeSender::class));
            self::assertTrue($container->getDefinition(GiftCardCodes::class)->isPublic());
            self::assertTrue($container->getDefinition(GiftCardCodes::class)->isAutowired());
        }

        self::assertSame(['shop@example.com', 'Gnome', null], \array_slice($this->load(['code_mail' => ['from' => 'shop@example.com', 'shop' => 'Gnome']])->getDefinition(MailerGiftCardCodeSender::class)->getArguments(), 2), 'no name beside the address');
    }

    /**
     * The code waits sealed under the kernel's secret, or the one given, and is opened before the email is signed.
     */
    public function testTheCodesAreSealedUntilTheTransportSendsThem(): void
    {
        $mail = ['from' => 'shop@example.com', 'shop' => 'Gnome'];
        $container = $this->load(['code_mail' => $mail]);
        $unsealer = $container->getDefinition(GiftCardCodeUnsealer::class);
        $seal = $unsealer->getArgument(0);

        self::assertSame(['%kernel.secret%'], $container->getDefinition(GiftCardCodeSeal::class)->getArguments());
        self::assertSame(['gift-card-secret'], $this->load(['code_mail' => [...$mail, 'secret' => 'gift-card-secret']])->getDefinition(GiftCardCodeSeal::class)->getArguments());
        self::assertInstanceOf(Reference::class, $seal);
        self::assertSame(GiftCardCodeSeal::class, (string) $seal);
        self::assertSame([['event' => MessageEvent::class, 'priority' => 128]], $unsealer->getTag('kernel.event_listener'));
        self::assertFalse($this->load([])->hasDefinition(GiftCardCodeUnsealer::class));
    }

    public function testWithDoctrineTheMappingIsPrepended(): void
    {
        $container = $this->withCore();
        $container->setParameter('kernel.bundles', ['DoctrineBundle' => DoctrineBundle::class]);
        $container->registerExtension($this->extensionNamed('doctrine'));

        $this->prepending()->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilCommerceStoredValueBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname((string) new ReflectionClass(PhilCommerceStoredValueBundle::class)->getFileName()).'/Domain/Model',
            'prefix' => 'Phil\CommerceStoredValueBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testWithoutDoctrineOnlyTheSellableIsRegistered(): void
    {
        $container = $this->load([], []);

        self::assertTrue($container->hasDefinition(GiftCardSellables::class));

        foreach ([GiftCards::class, GiftCardBatches::class, StoreCredits::class, StoredValuePayments::class, StoredValueLiability::class, StoredValueGateway::class, DoctrineStoredValueRepository::class, StoreCreditPrivacy::class] as $service) {
            self::assertFalse($container->hasDefinition($service), $service);
        }

        self::assertFalse($container->hasAlias(InstrumentRepository::class));
    }

    public function testWithoutDoctrineNothingIsPrepended(): void
    {
        $container = $this->withCore();
        $container->registerExtension($this->extensionNamed('doctrine'));

        $this->prepending()->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    public function testItRefusesToPrependWithoutTheCore(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('PhilCommerceStoredValueBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');

        $this->prepending()->prepend(new ContainerBuilder());
    }

    public function testTheMappingIsAdaptedToMySqlAsTheOrmLoadsIt(): void
    {
        self::assertSame([['event' => 'loadClassMetadata']], $this->load([])->getDefinition(BinaryKeysListener::class)->getTag('doctrine.event_listener'));
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, string> $bundles
     */
    private function load(array $config, array $bundles = ['DoctrineBundle' => DoctrineBundle::class]): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function withCore(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extensionNamed('phil_commerce'));

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCommerceStoredValueBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }

    private function prepending(): PrependExtensionInterface
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        return $extension;
    }

    private function extensionNamed(string $alias): Extension
    {
        return new class($alias) extends Extension {
            public function __construct(private readonly string $alias)
            {
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return $this->alias;
            }
        };
    }
}
