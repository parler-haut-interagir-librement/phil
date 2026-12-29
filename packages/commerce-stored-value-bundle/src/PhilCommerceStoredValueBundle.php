<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle;

use LogicException;
use Override;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender;
use Phil\CommerceStoredValueBundle\Application\GiftCardBatches;
use Phil\CommerceStoredValueBundle\Application\GiftCardCodes;
use Phil\CommerceStoredValueBundle\Application\GiftCards;
use Phil\CommerceStoredValueBundle\Application\GiftCardSellables;
use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\CommerceStoredValueBundle\Application\StoredValueGateway;
use Phil\CommerceStoredValueBundle\Application\StoredValueLiability;
use Phil\CommerceStoredValueBundle\Application\StoredValuePayments;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceStoredValueBundle\Infrastructure\Doctrine\DoctrineStoredValueRepository;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeSeal;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\GiftCardCodeUnsealer;
use Phil\CommerceStoredValueBundle\Infrastructure\Mailer\MailerGiftCardCodeSender;
use Phil\CommerceStoredValueBundle\Infrastructure\Privacy\StoreCreditPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use ReflectionClass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\MailerInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Stored value, a module of the core of commerce: digital gift cards — sold as a sellable, issued with a code, loaded,
 * voided, their codes sent by email — and customers' store credit, both spent as payments of the core, alone or beside
 * another method; and the value they hold at a moment, per currency. With `phil/privacy-bundle`, a customer's store credit
 * is part of their access and erasure requests.
 *
 * The module plugs into `phil/commerce-bundle`, and refuses to load without it. With DoctrineBundle, instruments and
 * their movements are mapped and stored.
 */
final class PhilCommerceStoredValueBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    public const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_commerce_stored_value';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('gift_card')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('label')
                            ->info('How a gift card line reads in an order, before its value.')
                            ->defaultValue('Gift card')
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('tax_category')
                            ->info('The tax category of a gift card sold: in most places, selling one is not taxed.')
                            ->defaultValue('exempt')
                            ->cannotBeEmpty()
                        ->end()
                        ->integerNode('max_value')
                            ->info('The highest value a gift card is sold at, in minor units.')
                            ->defaultValue(100_000)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('code_mail')
                    ->info('Sends the code of each gift card issued by email, through Symfony Mailer.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('from')
                            ->info('The address the codes are sent from.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('from_name')
                            ->info('The name shown beside that address.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('shop')
                            ->info('The name of the shop, as the emails name it.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('secret')
                            ->info('The secret the codes are sealed with until the transport sends them, under a key derived for this use alone. Changing it leaves the emails still queued unopenable.')
                            ->defaultValue('%kernel.secret%')
                            ->cannotBeEmpty()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $mail): bool => true === $mail['enabled'] && (!\is_string($mail['from']) || '' === trim($mail['from']) || !\is_string($mail['shop']) || '' === trim($mail['shop'])))
                        ->thenInvalid('Sending the codes by email takes the address they are sent from and the name of the shop.')
                    ->end()
                ->end()
            ->end();
    }

    /**
     * The check runs while extensions prepend, the one moment the container knows every registered extension;
     * each extension then loads in a container of its own.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('phil_commerce')) {
            throw new LogicException('PhilCommerceStoredValueBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');
        }

        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilCommerceStoredValueBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\CommerceStoredValueBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $giftCard = \is_array($config['gift_card'] ?? null) ? $config['gift_card'] : [];

        $services->set(GiftCardSellables::class)
            ->args([$giftCard['label'] ?? null, $giftCard['tax_category'] ?? null, $giftCard['max_value'] ?? null])
            ->tag('phil_commerce.sellable_resolver');
        $this->codeMail(\is_array($config['code_mail'] ?? null) ? $config['code_mail'] : [], $container);

        // The services below read a repository: Doctrine's — and the core's payments are stored with
        // Doctrine too. An application storing the module's data otherwise declares the services itself.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $services->set(StoredValueGateway::class)->autowire()->tag('phil_commerce.payment_gateway');

        foreach ([GiftCards::class, GiftCardBatches::class, StoreCredits::class, StoredValuePayments::class, StoredValueLiability::class] as $service) {
            $services->set($service)->autowire()->public();
        }

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        // The ports by reflection: the bundle class wires adapters, and names no class of the domain.
        foreach ([DoctrineStoredValueRepository::class] as $adapter) {
            $services->set($adapter)->args([service('doctrine.orm.entity_manager')]);

            foreach (new ReflectionClass($adapter)->getInterfaceNames() as $port) {
                $services->alias($port, $adapter)->public();
            }
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(StoreCreditPrivacy::class)
                ->autowire()
                ->tag(self::PRIVACY_EXPORTER_TAG)
                ->tag(self::PRIVACY_ERASER_TAG);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private function codeMail(array $config, ContainerConfigurator $container): void
    {
        if (true !== $config['enabled']) {
            return;
        }

        if (!interface_exists(MailerInterface::class)) {
            throw new LogicException('Sending the codes of gift cards by email needs symfony/mailer: install it, or disable phil_commerce_stored_value.code_mail.');
        }

        $services = $container->services();
        $services->set(GiftCardCodeSeal::class)->args([$config['secret'] ?? null]);
        $services->set(GiftCardCodeUnsealer::class)
            ->args([service(GiftCardCodeSeal::class)])
            ->tag('kernel.event_listener', ['event' => MessageEvent::class, 'priority' => GiftCardCodeUnsealer::PRIORITY]);
        $services->set(MailerGiftCardCodeSender::class)
            ->args([service(MailerInterface::class), service(GiftCardCodeSeal::class), $config['from'] ?? null, $config['shop'] ?? null, $config['from_name'] ?? null]);
        $services->alias(GiftCardCodeSender::class, MailerGiftCardCodeSender::class);
        $services->set(GiftCardCodes::class)->autowire()->public();
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
