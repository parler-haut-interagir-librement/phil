<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle;

use Override;
use Phil\GuardianConsent\Contract\GuardianLink;
use Phil\GuardianConsent\Contract\MinorStore;
use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\Contract\ProofStore;
use Phil\GuardianConsent\Contract\RequestStore;
use Phil\GuardianConsent\Contract\SubjectRights;
use Phil\GuardianConsent\Contract\Transactions;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\GuardianConsentRights;
use Phil\GuardianConsent\Jurisdiction;
use Phil\GuardianConsent\Jurisdictions;
use Phil\GuardianConsent\LeapDayRule;
use Phil\GuardianConsent\NoGuardianLink;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsent\TokenHasher;
use Phil\GuardianConsentBundle\Application\ConfiguredJurisdictions;
use Phil\GuardianConsentBundle\Application\Contract\CurrentMember;
use Phil\GuardianConsentBundle\Application\Contract\GuardianIdentifiers;
use Phil\GuardianConsentBundle\Application\Contract\MemberDirectory;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers;
use Phil\GuardianConsentBundle\Application\NoMemberDirectory;
use Phil\GuardianConsentBundle\Infrastructure\Console\SweepCommand;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineTransactions;
use Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController;
use Phil\GuardianConsentBundle\Infrastructure\Http\FormGuard;
use Phil\GuardianConsentBundle\Infrastructure\Http\MemberController;
use Phil\GuardianConsentBundle\Infrastructure\Http\Pages;
use Phil\GuardianConsentBundle\Infrastructure\Mailer\LinkOrigin;
use Phil\GuardianConsentBundle\Infrastructure\Mailer\MailerNotifier;
use Phil\GuardianConsentBundle\Infrastructure\Privacy\GuardianConsentPrivacy;
use Phil\GuardianConsentBundle\Infrastructure\Security\TokenCurrentMember;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Request;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * phil/guardian-consent in Symfony: the minors, the requests and the dated proofs kept by Doctrine ORM, the
 * confirmation emailed by Mailer, the pages where the member asks and confirms their own choices, the page where the
 * holder of parental authority answers, the daily sweep, and the module of phil/privacy-bundle.
 *
 * ```yaml
 * phil_guardian_consent:
 *     token_keys: ['%env(GUARDIAN_CONSENT_TOKEN_KEY)%']
 *     guardian_key: '%env(GUARDIAN_CONSENT_GUARDIAN_KEY)%'
 *     features:
 *         messages: Private messages
 *         public-profile: Public profile
 *     notice: { version: '2026-01', url: 'https://example.org/privacy' }
 *     mailer: { from: 'no-reply@example.org' }
 * ```
 */
final class PhilGuardianConsentBundle extends AbstractBundle
{
    /** The tags of phil/privacy-bundle, named here since the bundle does not depend on it. */
    private const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    private const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_guardian_consent';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('token_keys')
                    ->info('The keys that hash the confirmation tokens, at least 32 bytes each: the active one first, then up to seven it replaced.')
                    ->isRequired()
                    ->requiresAtLeastOneElement()
                    ->scalarPrototype()->end()
                ->end()
                ->scalarNode('guardian_key')
                    ->info('The key that names a guardian from their address, at least 32 bytes; changing it makes every guardian a new one.')
                    ->isRequired()
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('features')
                    ->info('The features a guardian consents to one by one, by name, each with the label the pages show.')
                    ->isRequired()
                    ->requiresAtLeastOneElement()
                    ->useAttributeAsKey('name')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('notice')
                    ->isRequired()
                    ->children()
                        ->scalarNode('version')->info('The version of the text the consent is given on, kept in every proof.')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('url')->info('Where the pages link to that text; none when null. {version} stands for the version shown.')->defaultNull()->end()
                    ->end()
                ->end()
                ->integerNode('request_lifetime_days')->info('The days a request may be answered.')->defaultValue(7)->min(1)->max(GuardianConsent::MAX_REQUEST_LIFETIME_DAYS)->end()
                ->integerNode('retention_days')->info('The days an unanswered request is kept after it expires, before the sweep erases it.')->defaultValue(30)->min(0)->max(GuardianConsent::MAX_RETENTION_DAYS)->end()
                ->scalarNode('default_jurisdiction')->info('The code of the jurisdiction of a member registered without one.')->defaultValue(Jurisdiction::QUEBEC)->end()
                ->arrayNode('jurisdictions')
                    ->info('The jurisdictions served, by ISO 3166 code; none: Québec alone, 14 and 18 years.')
                    ->useAttributeAsKey('code')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->children()
                            ->integerNode('consent_age')->isRequired()->end()
                            ->integerNode('majority_age')->isRequired()->end()
                            ->scalarNode('time_zone')->isRequired()->cannotBeEmpty()->end()
                            ->enumNode('leap_day')->values(array_map(static fn (LeapDayRule $rule): string => $rule->value, LeapDayRule::cases()))->defaultValue(LeapDayRule::FirstOfMarch->value)->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('layout')->info('The template the pages extend, which defines the blocks "title" and "content".')->defaultValue(Pages::DEFAULT_LAYOUT)->end()
                ->arrayNode('mailer')
                    ->info('The messages sent by Mailer; unset when "notifier" names the application\'s.')
                    ->canBeUnset()
                    ->children()
                        ->scalarNode('from')->info('The address the messages are sent from.')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('public_origin')->info('The canonical address of the site, such as https://example.org, that the links of the messages point to; null takes the host of the request, which framework.trusted_hosts must then bound. In the prod environment, the bundle refuses to boot when neither is set.')->defaultNull()->end()
                    ->end()
                ->end()
                ->scalarNode('notifier')->info('The service id of a Notifier of the application, in place of the Mailer one.')->defaultNull()->end()
                ->scalarNode('guardian_link')->info("The service id of a GuardianLink, naming the adults who manage a member's account.")->defaultNull()->end()
                ->scalarNode('member_directory')->info("The service id of a MemberDirectory, giving a member's name and address.")->defaultNull()->end()
                ->scalarNode('current_member')->info('The service id of a CurrentMember; by default, the identifier of the Symfony user signed in.')->defaultNull()->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => !isset($config['mailer']) && null === $config['notifier'])
                ->thenInvalid('A notifier sends the confirmation: set phil_guardian_consent.mailer.from, or phil_guardian_consent.notifier.')
            ->end();
    }

    /**
     * Refuses to boot, in the `prod` environment, when the messages are sent by Mailer and their links would take the
     * host of the request: no `mailer.public_origin` and no `framework.trusted_hosts`. The origin is read here, once
     * its environment variable is known.
     */
    #[Override]
    public function boot(): void
    {
        // Unset until the kernel gives the container, which it does before booting a bundle.
        $container = $this->container ?? null;

        if (!$container instanceof ContainerInterface || !$container->hasParameter(LinkOrigin::PARAMETER)) {
            return;
        }

        $origin = $container->getParameter(LinkOrigin::PARAMETER);
        $environment = $container->getParameter('kernel.environment');

        LinkOrigin::assertBound(LinkOrigin::read(\is_string($origin) ? $origin : null, true === $container->getParameter('kernel.debug')), \is_string($environment) ? $environment : '', Request::getTrustedHosts());
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilGuardianConsentBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\GuardianConsentBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{token_keys: list<string>, guardian_key: string, features: array<string, string>, notice: array{version: string, url: string|null}, request_lifetime_days: int, retention_days: int, default_jurisdiction: string, jurisdictions: array<string, array{consent_age: int, majority_age: int, time_zone: string, leap_day: string}>, layout: string, mailer?: array{from: string, public_origin: string|null}, notifier: string|null, guardian_link: string|null, member_directory: string|null, current_member: string|null} $config */
        // Read now, so that a feature, a version or a jurisdiction the configuration gets wrong stops the container
        // from building. The keys come from the environment, read only when the services are built.
        new FeatureCatalog($config['features']);
        new NoticeVersion($config['notice']['version']);
        ConfiguredJurisdictions::from($config['default_jurisdiction'], $config['jurisdictions']);

        $services = $container->services();
        $entities = service('doctrine.orm.entity_manager');

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(DoctrineMinorStore::class)->args([$entities]);
        $services->alias(MinorStore::class, DoctrineMinorStore::class);
        $services->set(DoctrineRequestStore::class)->args([$entities]);
        $services->alias(RequestStore::class, DoctrineRequestStore::class);
        $services->set(DoctrineProofStore::class)->args([$entities]);
        $services->alias(ProofStore::class, DoctrineProofStore::class);
        $services->set(DoctrineTransactions::class)->args([$entities]);
        $services->alias(Transactions::class, DoctrineTransactions::class);

        $services->set(TokenHasher::class)->args($config['token_keys']);
        $services->set(Jurisdictions::class)->factory(ConfiguredJurisdictions::from(...))->args([$config['default_jurisdiction'], $config['jurisdictions']]);
        $services->set(FeatureCatalog::class)->args([$config['features']]);
        $services->set(NoticeVersion::class)->args([$config['notice']['version']]);
        $services->set(KeyedGuardianIdentifiers::class)->args([$config['guardian_key']]);
        $services->alias(GuardianIdentifiers::class, KeyedGuardianIdentifiers::class);
        $services->set(NoGuardianLink::class);
        $services->alias(GuardianLink::class, $config['guardian_link'] ?? NoGuardianLink::class);
        $services->set(NoMemberDirectory::class);
        $services->alias(MemberDirectory::class, $config['member_directory'] ?? NoMemberDirectory::class);
        $services->set(TokenCurrentMember::class)->args([service('security.token_storage')->nullOnInvalid()]);
        $services->alias(CurrentMember::class, $config['current_member'] ?? TokenCurrentMember::class);

        if (isset($config['mailer'])) {
            $builder->setParameter(LinkOrigin::PARAMETER, $config['mailer']['public_origin']);
            $services->set(LinkOrigin::class)->args(['%'.LinkOrigin::PARAMETER.'%', '%kernel.debug%']);
            $services->set(MailerNotifier::class)->args([
                service('mailer.transports'),
                service('twig'),
                service('router'),
                service(FeatureCatalog::class),
                service(MemberDirectory::class),
                $config['mailer']['from'],
                service(LinkOrigin::class),
            ]);
        }

        $services->alias(Notifier::class, $config['notifier'] ?? MailerNotifier::class);

        $services->set(GuardianConsent::class)
            ->args([
                '$minors' => service(MinorStore::class),
                '$requests' => service(RequestStore::class),
                '$proofs' => service(ProofStore::class),
                '$notifier' => service(Notifier::class),
                '$hasher' => service(TokenHasher::class),
                '$clock' => service('clock'),
                '$jurisdictions' => service(Jurisdictions::class),
                '$events' => service('event_dispatcher')->nullOnInvalid(),
                '$link' => service(GuardianLink::class),
                '$requestLifetimeDays' => $config['request_lifetime_days'],
                '$retentionDays' => $config['retention_days'],
                '$transactions' => service(Transactions::class),
            ])
            ->public();
        $services->set(GuardianConsentRights::class)->args([service(MinorStore::class), service(RequestStore::class), service(ProofStore::class)]);
        $services->alias(SubjectRights::class, GuardianConsentRights::class)->public();

        $services->set(Pages::class)->args([service('twig'), $config['layout'], $config['notice']['url'], $config['notice']['version']]);
        $services->set(FormGuard::class)->args([service('security.csrf.token_manager')]);
        $services->set(MemberController::class)
            ->args([service(GuardianConsent::class), service(FeatureCatalog::class), service(NoticeVersion::class), service(CurrentMember::class), service(GuardianIdentifiers::class), service(FormGuard::class), service(Pages::class), service('router')])
            ->tag('controller.service_arguments')
            ->public();
        $services->set(ConfirmationController::class)
            ->args([service(GuardianConsent::class), service(FeatureCatalog::class), service(MemberDirectory::class), service(Pages::class)])
            ->tag('controller.service_arguments')
            ->public();

        if (class_exists(Command::class)) {
            $services->set(SweepCommand::class)->args([service(GuardianConsent::class)])->tag('console.command');
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(GuardianConsentPrivacy::class)
                ->args([service(SubjectRights::class), service(GuardianIdentifiers::class), service(Transactions::class)])
                ->tag(self::PRIVACY_EXPORTER_TAG)
                ->tag(self::PRIVACY_ERASER_TAG);
        }
    }
}
