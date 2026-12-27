<?php

declare(strict_types=1);

namespace Phil\MembershipBundle;

use DateTimeZone;
use Override;
use Phil\CommerceSubscriptionBundle\Application\Contract\OrganizationMembership;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\MembershipBundle\Application\ConfiguredLevels;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\RenewalReminders;
use Phil\MembershipBundle\Application\Standing;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Infrastructure\Commerce\AttachedOrganizations;
use Phil\MembershipBundle\Infrastructure\Commerce\SubscriptionMemberships;
use Phil\MembershipBundle\Infrastructure\Console\RemindRenewalsCommand;
use Phil\MembershipBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository;
use Phil\MembershipBundle\Infrastructure\Http\CardController;
use Phil\MembershipBundle\Infrastructure\Privacy\MembershipPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Membership in an organization, paid through the commerce: levels with a term and a grace period, statuses computed
 * from dates, seniority kept across renewals, memberships from several sources side by side, attached members, counted
 * uses, quotas and products a level opens, member cards checked by a QR code, renewal reminders and the roster at a
 * date.
 *
 * With DoctrineBundle, memberships are mapped and stored; with phil/commerce-subscription-bundle's events, each paid
 * period of an offer a level names grants or extends a membership.
 *
 * ```yaml
 * phil_membership:
 *     timezone: America/Toronto
 *     levels:
 *         family:
 *             term: fixed
 *             months: 12
 *             grace_days: 30
 *             attached_members: 4
 *             quotas: { guest-tickets: 2 }
 *             offers: [family-yearly]
 * ```
 */
final class PhilMembershipBundle extends AbstractBundle
{
    /** The tag of phil/privacy-bundle, named here since the bundle does not depend on it. */
    private const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    #[Override]
    protected string $extensionAlias = 'phil_membership';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('timezone')
                    ->info("The organization's time zone, where fixed periods end at midnight; PHP's default time zone when null.")
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $timezone): bool => null !== $timezone && !\in_array($timezone, DateTimeZone::listIdentifiers(), true))
                        ->thenInvalid('%s is not a time zone identifier, as "America/Toronto".')
                    ->end()
                ->end()
                ->arrayNode('levels')
                    ->info('The levels of membership, by code.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->enumNode('term')
                                ->info("anniversary: from the day of joining or renewing; fixed: on the organization's calendar, from the anchor; lifetime: never ends.")
                                ->values(['anniversary', 'fixed', 'lifetime'])
                                ->defaultValue('anniversary')
                            ->end()
                            ->integerNode('months')->info('How many months a period lasts; a fixed one lasts 1, 2, 3, 4, 6 or 12.')->defaultValue(12)->end()
                            ->scalarNode('anchor')->info('Where fixed periods start, as MM-DD with a day up to 28: "01-01" for the calendar year.')->defaultValue('01-01')->end()
                            ->integerNode('grace_days')->info('How many days after its end a membership stays in good standing and renews without a break.')->defaultValue(0)->min(0)->max(366)->end()
                            ->integerNode('uses')->info('How many uses a membership serves, null for no limit.')->defaultNull()->min(1)->end()
                            ->booleanNode('parallel_use')->info('Whether a membership serves two uses over the same time.')->defaultTrue()->end()
                            ->booleanNode('transferable')->info('Whether a membership serves someone other than its holder and attached members.')->defaultFalse()->end()
                            ->integerNode('attached_members')->info("How many members a holder attaches: a family, an organization's staff.")->defaultValue(0)->min(0)->end()
                            ->arrayNode('quotas')
                                ->info('The quantity of each quota the level grants, by key: guest tickets, bookings.')
                                ->useAttributeAsKey('key')
                                ->integerPrototype()->min(0)->end()
                            ->end()
                            ->arrayNode('offers')
                                ->info('The codes of the subscription offers of phil/commerce-subscription-bundle that pay the level.')
                                ->scalarPrototype()->cannotBeEmpty()->end()
                            ->end()
                            ->arrayNode('products')
                                ->info('The products the level opens to its members, as the application names them.')
                                ->scalarPrototype()->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('default_quotas')
                    ->info('The quantity of each quota for someone no level grants it to.')
                    ->useAttributeAsKey('key')
                    ->integerPrototype()->min(0)->end()
                ->end()
                ->arrayNode('reminders')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('days_before')->info('How many days before its end a membership is reminded.')->defaultValue(30)->min(1)->max(366)->end()
                        ->integerNode('batch')->info('How many reminders one run dispatches at most.')->defaultValue(500)->min(1)->max(10000)->end()
                    ->end()
                ->end()
                ->booleanNode('organizations')
                    ->info("Whether phil/commerce-subscription-bundle reads its organizations from the memberships: a member attached to a membership uses the holder's subscriptions.")
                    ->defaultFalse()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilMembershipBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\MembershipBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{timezone: string|null, levels: array<string, array{term: string, months: int, anchor: string, grace_days: int, uses: int|null, parallel_use: bool, transferable: bool, attached_members: int, quotas: array<string, int>, offers: list<string>, products: list<string>}>, default_quotas: array<string, int>, reminders: array{days_before: int, batch: int}, organizations: bool} $config */
        ConfiguredLevels::catalog($config['levels']);

        // Every service reads the memberships stored by Doctrine. An application storing them otherwise declares the
        // services itself, with its own MembershipRepository.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $services = $container->services();
        $services->set(LevelCatalog::class)->factory(ConfiguredLevels::catalog(...))->args([$config['levels']])->public();
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(DoctrineMembershipRepository::class)->args([service('doctrine.orm.entity_manager')]);
        $services->alias(MembershipRepository::class, DoctrineMembershipRepository::class)->public();
        $services->set(Memberships::class)
            ->args([
                service(MembershipRepository::class),
                service(LevelCatalog::class),
                inline_service(DateTimeZone::class)->args([$config['timezone'] ?? date_default_timezone_get()]),
                service('event_dispatcher')->nullOnInvalid(),
            ])
            ->public();
        $services->set(Standing::class)
            ->args([service(MembershipRepository::class), service(LevelCatalog::class), $config['default_quotas']])
            ->public();
        $services->set(RenewalReminders::class)
            ->args([service(MembershipRepository::class), service('event_dispatcher'), $config['reminders']['days_before'], $config['reminders']['batch']])
            ->public();
        $services->set(CardController::class)
            ->args([service(Standing::class), service('clock')])
            ->public()
            ->tag('controller.service_arguments');
        $services->set(SubscriptionMemberships::class)
            ->args([service(Memberships::class), service(LevelCatalog::class)])
            ->tag('kernel.event_listener', ['event' => SubscriptionRenewed::class, 'method' => 'onRenewed'])
            ->tag('kernel.event_listener', ['event' => SubscriptionEnded::class, 'method' => 'onEnded']);

        if (class_exists(Command::class)) {
            $services->set(RemindRenewalsCommand::class)
                ->args([service(RenewalReminders::class), service('clock'), service('doctrine.orm.entity_manager')])
                ->tag('console.command');
        }

        if ($config['organizations']) {
            $services->set(AttachedOrganizations::class)->args([service(MembershipRepository::class), service('clock')]);
            $services->alias(OrganizationMembership::class, AttachedOrganizations::class)->public();
        }

        if (interface_exists(PersonalDataExporter::class) && $this->hasBundle($builder, 'PhilPrivacyBundle')) {
            $services->set(MembershipPrivacy::class)
                ->args([service(MembershipRepository::class)])
                ->tag(self::PRIVACY_EXPORTER_TAG);
        }
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
