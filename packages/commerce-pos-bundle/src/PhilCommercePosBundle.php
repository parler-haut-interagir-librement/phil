<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle;

use LogicException;
use Override;
use Phil\CommercePosBundle\Application\CashDifferences;
use Phil\CommercePosBundle\Application\CashierSwitch;
use Phil\CommercePosBundle\Application\CashSessions;
use Phil\CommercePosBundle\Application\Contract\PaymentTerminal;
use Phil\CommercePosBundle\Application\Contract\TillDrawForm;
use Phil\CommercePosBundle\Application\CustomerDisplay;
use Phil\CommercePosBundle\Application\DiscountLabels;
use Phil\CommercePosBundle\Application\Layaways;
use Phil\CommercePosBundle\Application\LineNotes;
use Phil\CommercePosBundle\Application\OfflineSales;
use Phil\CommercePosBundle\Application\QrPayments;
use Phil\CommercePosBundle\Application\ReceiptWording;
use Phil\CommercePosBundle\Application\RegisterCheckout;
use Phil\CommercePosBundle\Application\RegisterGateway;
use Phil\CommercePosBundle\Application\RegisterPayments;
use Phil\CommercePosBundle\Application\Registers;
use Phil\CommercePosBundle\Application\SalePresets;
use Phil\CommercePosBundle\Application\SaleTaxZones;
use Phil\CommercePosBundle\Application\TerminalAdapters;
use Phil\CommercePosBundle\Application\TerminalGateway;
use Phil\CommercePosBundle\Application\TerminalPayments;
use Phil\CommercePosBundle\Application\ThermalReceipt;
use Phil\CommercePosBundle\Application\TillDraws;
use Phil\CommercePosBundle\Domain\ValueObject\DiscountLabel;
use Phil\CommercePosBundle\Infrastructure\Console\ListUntaxedSalesCommand;
use Phil\CommercePosBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommercePosBundle\Infrastructure\Doctrine\DoctrinePosRepository;
use Phil\CommercePosBundle\Infrastructure\Http\OfflineSaleController;
use Phil\CommercePosBundle\Infrastructure\Http\TerminalNotificationController;
use Phil\CommercePosBundle\Infrastructure\Terminal\FakePaymentTerminal;
use ReflectionClass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\InlineServiceConfigurator;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * The register, a module of the core of commerce: tills and their sessions — float, cash in and out, the count and
 * the end-of-day report —, cash rounded to the coins in use, recorded methods, connected terminals driven by the
 * server, payment by QR code, held sales, tips, line notes, discount labels, layaways, sale presets, the customer
 * display, the thermal receipt, draws entered at the counter, the cashier switch by PIN, and the sales the main
 * register rang up offline, imported once it is back online.
 *
 * The module plugs into `phil/commerce-bundle`, and refuses to load without it. Every service reads its storage and
 * the core's, both Doctrine's: they are registered with DoctrineBundle only.
 */
final class PhilCommercePosBundle extends AbstractBundle
{
    /** The tag of the payment terminal adapters, given by autoconfiguration. */
    public const string PAYMENT_TERMINAL_TAG = 'phil_commerce_pos.payment_terminal';

    /** The tag of the forms that enter draws at the counter, given by autoconfiguration. */
    public const string TILL_DRAW_FORM_TAG = 'phil_commerce_pos.till_draw_form';

    private const string CONTROLLERS_DIR = __DIR__.'/../assets/src';

    #[Override]
    protected string $extensionAlias = 'phil_commerce_pos';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('recorded_methods')
                    ->info('The methods the register records without processing them: a card on a terminal that is not connected, a cheque.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $method): bool => !\is_string($method) || 1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method) || 'cash' === $method)
                            ->thenInvalid('A recorded method is a payment method of up to 32 lowercase letters, digits or "_", and not "cash": %s.')
                        ->end()
                    ->end()
                    ->defaultValue(['debit', 'credit'])
                ->end()
                ->arrayNode('qr_payment_methods')
                    ->info('The online methods of the core the register may show as a QR code, for the customer to pay on their phone; none by default.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $method): bool => !\is_string($method) || 1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method) || 'cash' === $method)
                            ->thenInvalid('A QR payment method is a payment method of up to 32 lowercase letters, digits or "_", and not "cash": %s.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('discount_labels')
                    ->info('The discount labels the scanner reads, by their barcode: an amount off in minor units, or a share in basis points, and a reason.')
                    // A barcode is read as printed: "DMG-20" stays "DMG-20".
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->integerNode('amount')->defaultNull()->min(1)->end()
                            ->integerNode('share')->defaultNull()->min(1)->max(10_000)->end()
                            ->scalarNode('reason')->isRequired()->cannotBeEmpty()->end()
                        ->end()
                        ->validate()
                            ->ifTrue(static fn (array $label): bool => (null === $label['amount']) === (null === $label['share']))
                            ->thenInvalid('A discount label takes either an amount or a share off: %s.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('receipt')
                    ->info('The words of the thermal receipt, and how its amounts read.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('order')->defaultValue('Order')->cannotBeEmpty()->end()
                        ->scalarNode('subtotal')->defaultValue('Subtotal')->cannotBeEmpty()->end()
                        ->scalarNode('total')->defaultValue('Total')->cannotBeEmpty()->end()
                        ->scalarNode('included')->defaultValue('Incl.')->cannotBeEmpty()->end()
                        ->scalarNode('rounding')->defaultValue('Rounding')->cannotBeEmpty()->end()
                        ->scalarNode('tendered')->defaultValue('Tendered')->cannotBeEmpty()->end()
                        ->scalarNode('change')->defaultValue('Change')->cannotBeEmpty()->end()
                        ->scalarNode('you_save')->defaultValue('You save')->cannotBeEmpty()->end()
                        ->enumNode('decimal_separator')->values(['.', ','])->defaultValue('.')->end()
                        ->arrayNode('methods')
                            ->info('How each payment method reads, by method: "cash" => "Espèces".')
                            ->useAttributeAsKey('method')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('tip_label')
                    ->info('How a tip reads on the receipt.')
                    ->defaultValue('Tip')
                    ->cannotBeEmpty()
                ->end()
                ->integerNode('layaway_deposit')
                    ->info('The share of an order paid before it is put aside, in parts per million: 200000 for 20 %.')
                    ->defaultValue(200_000)
                    ->min(0)
                    ->max(1_000_000)
                ->end()
                ->integerNode('cash_difference_threshold')
                    ->info('The cash over or short, in minor units, beyond which the cash-difference report flags a session; none when null.')
                    ->defaultNull()
                    ->min(0)
                ->end()
                ->arrayNode('closing')
                    ->info('How a drawer is counted at the close.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('blind')
                            ->info("Counts the drawer blind: an open session's report, and so what the drawer should hold, is refused until the count is entered, unless revealed.")
                            ->defaultFalse()
                        ->end()
                        ->integerNode('approval_threshold')
                            ->info('The cash over or short, in minor units, beyond which a close waits for someone other than the person who closed it to approve it; none when null.')
                            ->defaultNull()
                            ->min(0)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('terminals')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('method')
                            ->info('The payment method of the core under which connected terminals take payments.')
                            ->defaultValue('card_present')
                            ->validate()
                                ->ifTrue(static fn (mixed $method): bool => !\is_string($method) || 1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method) || 'cash' === $method)
                                ->thenInvalid('The terminals\' method is a payment method of up to 32 lowercase letters, digits or "_", and not "cash": %s.')
                            ->end()
                        ->end()
                        ->booleanNode('fake')
                            ->info('Registers the fake terminal adapter, "fake", which signs its notifications with the kernel secret: for tests and development only.')
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('cashier_pin')
                    ->info('The cashier switch by PIN on a shared register, off by default.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('limiter')
                            ->info('The service id of the rate limiter factory that bounds PIN attempts: "limiter.cashier_pin" for framework.rate_limiter.cashier_pin.')
                            ->defaultNull()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $pin): bool => true === $pin['enabled'] && !\is_string($pin['limiter']))
                        ->thenInvalid('The cashier switch by PIN names the rate limiter that bounds its attempts: set cashier_pin.limiter.')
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
            throw new LogicException('PhilCommercePosBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');
        }

        // The Stimulus controllers under the name Symfony UX gives the controllers of a package, for AssetMapper to serve.
        if ($builder->hasExtension('asset_mapper')) {
            $container->extension('asset_mapper', ['paths' => [self::CONTROLLERS_DIR => '@phil/commerce-pos-bundle']]);
        }

        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilCommercePosBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\CommercePosBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Every service reads the module's repositories and the core's orders and payments, Doctrine's all. An
        // application storing them otherwise declares the services itself.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $builder->registerForAutoconfiguration(PaymentTerminal::class)->addTag(self::PAYMENT_TERMINAL_TAG);
        $builder->registerForAutoconfiguration(TillDrawForm::class)->addTag(self::TILL_DRAW_FORM_TAG);

        /** @var array{method: string, fake: bool} $terminals */
        $terminals = $config['terminals'];
        /** @var array{enabled: bool, limiter: string|null} $pin */
        $pin = $config['cashier_pin'];
        /** @var array{blind: bool, approval_threshold: int|null} $closing */
        $closing = $config['closing'];
        $services = $container->services();
        $services->set(RegisterGateway::class)->args([$config['recorded_methods'] ?? []])->tag('phil_commerce.payment_gateway');
        $services->set(RegisterCheckout::class)->autowire()->public()->arg('$tipLabel', $config['tip_label'] ?? null);
        $services->set(Layaways::class)->autowire()->public()->arg('$deposit', $config['layaway_deposit'] ?? null);
        $services->set(CashDifferences::class)->autowire()->public()->arg('$threshold', $config['cash_difference_threshold'] ?? null);
        $services->set(CashSessions::class)->autowire()->public()->arg('$blindCount', $closing['blind'])->arg('$approvalThreshold', $closing['approval_threshold']);
        $services->set(TerminalAdapters::class)->args([tagged_iterator(self::PAYMENT_TERMINAL_TAG)]);
        $services->set(TerminalGateway::class)->autowire()->arg('$method', $terminals['method'])->tag('phil_commerce.payment_gateway');
        /** @var array<string, array{amount: int|null, share: int|null, reason: string}> $labels */
        $labels = $config['discount_labels'];
        /** @var array{order: string, subtotal: string, total: string, included: string, rounding: string, tendered: string, change: string, you_save: string, decimal_separator: string, methods: array<string, string>} $receipt */
        $receipt = $config['receipt'];
        $services->set(QrPayments::class)->autowire()->public()->arg('$methods', $config['qr_payment_methods']);
        $services->set(DiscountLabels::class)->autowire()->public()->arg('$labels', array_map(
            static fn (string $code, array $label): InlineServiceConfigurator => null === $label['amount']
                ? inline_service(DiscountLabel::class)->factory([DiscountLabel::class, 'share'])->args([$code, $label['share'], $label['reason']])
                : inline_service(DiscountLabel::class)->factory([DiscountLabel::class, 'amount'])->args([$code, $label['amount'], $label['reason']]),
            array_keys($labels),
            $labels,
        ));
        $services->set(ThermalReceipt::class)->autowire()->public()->arg('$wording', inline_service(ReceiptWording::class)->args([
            $receipt['order'], $receipt['subtotal'], $receipt['total'], $receipt['included'], $receipt['rounding'], $receipt['tendered'], $receipt['change'], $receipt['you_save'], $receipt['decimal_separator'], $receipt['methods'],
        ]));
        $services->set(TillDraws::class)->autowire()->public()->arg('$forms', tagged_iterator(self::TILL_DRAW_FORM_TAG));

        foreach ([Registers::class, RegisterPayments::class, OfflineSales::class, TerminalPayments::class, SalePresets::class, CustomerDisplay::class, LineNotes::class, SaleTaxZones::class] as $service) {
            $services->set($service)->autowire()->public();
        }

        if ($terminals['fake']) {
            $services->set(FakePaymentTerminal::class)->args(['%kernel.secret%'])->public()
                ->tag(self::PAYMENT_TERMINAL_TAG)
                ->tag('kernel.reset', ['method' => 'reset']);
        }

        if (class_exists(Command::class)) {
            $services->set(ListUntaxedSalesCommand::class)->autowire()->tag('console.command');
        }

        $this->loadCashierSwitch($pin['enabled'], $pin['limiter'], $container);

        foreach ([OfflineSaleController::class, TerminalNotificationController::class] as $controller) {
            $services->set($controller)->autowire()->public()->tag('controller.service_arguments');
        }

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        // The ports by reflection: the bundle class wires adapters, and names no class of the domain.
        foreach ([DoctrinePosRepository::class] as $adapter) {
            $services->set($adapter)->args([service('doctrine.orm.entity_manager')]);

            foreach (new ReflectionClass($adapter)->getInterfaceNames() as $port) {
                $services->alias($port, $adapter)->public();
            }
        }
    }

    /**
     * The switch is wired either way, and stays off — refusing every PIN — until the application enables it with a
     * rate limiter; it then hashes PINs with PHP's native algorithm, as Symfony's `auto` hasher does.
     *
     * @param string|null $limiter the service id of the rate limiter factory, which the configuration requires once enabled
     */
    private function loadCashierSwitch(bool $enabled, ?string $limiter, ContainerConfigurator $container): void
    {
        $switch = $container->services()->set(CashierSwitch::class)->autowire()->public();

        if (!$enabled || null === $limiter) {
            $switch->arg('$hasher', null)->arg('$limiter', null);

            return;
        }

        if (!class_exists(NativePasswordHasher::class) || !interface_exists(RateLimiterFactoryInterface::class)) {
            throw new LogicException('The cashier switch by PIN hashes with symfony/password-hasher and bounds its attempts with symfony/rate-limiter: require both.');
        }

        $container->services()->set('phil_commerce_pos.cashier_pin_hasher', NativePasswordHasher::class);
        $switch->arg('$hasher', service('phil_commerce_pos.cashier_pin_hasher'))->arg('$limiter', service($limiter));
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
