<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\GuardianConsent;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\Contract\ResponseStore;
use Phil\Listings\KindPolicies;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingKind;
use Phil\Listings\Moderation;
use Phil\Listings\Responder;
use Phil\MatchmakingBundle\Application\ContactCards;
use Phil\MatchmakingBundle\Application\ContactCodeSigner;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Contract\ContactExchanges;
use Phil\MatchmakingBundle\Domain\Contract\Participation;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Contract\ResponseRecords;
use Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns;
use Phil\MatchmakingBundle\Domain\MatchmakingTerms;
use Phil\MatchmakingBundle\Infrastructure\Console\SweepCommand;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalContactExchanges;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponseRecords;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\DbalResponses;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingSchemaListener;
use Phil\MatchmakingBundle\Infrastructure\Doctrine\MatchmakingTables;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryContactExchanges;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryPartnerListings;
use Phil\MatchmakingBundle\Infrastructure\Memory\InMemoryResponses;
use Phil\MatchmakingBundle\Infrastructure\Participation\AdultsOnlyParticipation;
use Phil\MatchmakingBundle\Infrastructure\Participation\GuardianConsentParticipation;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Searches for partners as one kind of phil/listings listing. The application gives the services of `BlockList` and
 * `MemberAges`, and with the "service" store those of `PartnerListings`, `ResponseRecords`, `ResponseStore` and
 * `ContactExchanges`; the "doctrine" store keeps them in four Doctrine DBAL tables added to the schema the ORM
 * generates. With the default participation, the application gives the `GuardianConsent` service of
 * phil/guardian-consent; with response times shown, that of `ResponseTimeOptIns`. It schedules
 * `phil:matchmaking:sweep`.
 *
 * ```yaml
 * phil_matchmaking:
 *     kind: partners
 *     store: doctrine
 *     contact_url: 'https://example.com/contact'
 *     lifetime_days: 30
 *     participation: guardian_consent
 *     default_acceptance: application
 *     answer_days: 7
 * ```
 *
 * @phpstan-type Config array{
 *     enabled: bool,
 *     kind: string,
 *     store: string,
 *     connection: string,
 *     table_prefix: string,
 *     lifetime_days: int,
 *     reminder_days: int,
 *     extension_days: int,
 *     max_extensions: int,
 *     moderation: string,
 *     reports_to_hide: int,
 *     minimum_age: ?int,
 *     max_open_responses: int,
 *     participation: string,
 *     guardian_feature: string,
 *     adult_age: int,
 *     default_acceptance: string,
 *     answer_days: int,
 *     response_time: bool,
 *     contact_secret: string,
 *     contact_url: string,
 *     contact_code_minutes: int,
 * }
 */
final class PhilMatchmakingBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_matchmaking';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('kind')
                    ->info('The kind of listing a search for partners is, distinct from the other kinds of the site.')
                    ->cannotBeEmpty()
                    ->defaultValue('partners')
                ->end()
                ->enumNode('store')
                    ->info('Where the listings, responses, their records and the exchanges of contacts live: "service", the application\'s services of PartnerListings, ResponseRecords, ResponseStore and ContactExchanges, "doctrine", four Doctrine DBAL tables, or "memory" for tests.')
                    ->values(['service', 'doctrine', 'memory'])
                    ->defaultValue('service')
                ->end()
                ->scalarNode('connection')
                    ->info('With "doctrine", the Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table_prefix')
                    ->info('With "doctrine", the prefix of the four tables: <prefix>listing, <prefix>response, <prefix>response_record and <prefix>contact_exchange.')
                    ->defaultValue(MatchmakingTables::DEFAULT_PREFIX)
                    ->validate()->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match(MatchmakingTables::PREFIX_PATTERN, $prefix))->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')->end()
                ->end()
                ->integerNode('lifetime_days')
                    ->info('How long a search stays published: 1 to 365 days.')
                    ->defaultValue(30)
                ->end()
                ->integerNode('reminder_days')
                    ->info('How many days before its expiry the author is reminded to extend it; 0 for no reminder.')
                    ->defaultValue(3)
                ->end()
                ->integerNode('extension_days')
                    ->info('How many days one extension adds: 1 to 365.')
                    ->defaultValue(30)
                ->end()
                ->integerNode('max_extensions')
                    ->info('How many times a search may be extended: 0 to 52.')
                    ->defaultValue(3)
                ->end()
                ->enumNode('moderation')
                    ->info('Whether a moderator reads a search before or after it is published.')
                    ->values(array_map(static fn (Moderation $moderation): string => $moderation->value, Moderation::cases()))
                    ->defaultValue(Moderation::AfterPublication->value)
                ->end()
                ->integerNode('reports_to_hide')
                    ->info("How many distinct members' reports hide a published search until a moderator decides: 1 to 100.")
                    ->defaultValue(3)
                ->end()
                ->integerNode('minimum_age')
                    ->info('The youngest age that may answer any search; a search may ask for an older one. Null for none.')
                    ->defaultNull()
                ->end()
                ->integerNode('max_open_responses')
                    ->info('How many pending and accepted responses one search takes: 1 to 10 000.')
                    ->defaultValue(100)
                ->end()
                ->enumNode('participation')
                    ->info('Who may take part: "guardian_consent", a minor once a guardian consented through phil/guardian-consent, or "adults_only", a member of known age at least the adult age.')
                    ->values(['guardian_consent', 'adults_only'])
                    ->defaultValue('guardian_consent')
                ->end()
                ->scalarNode('guardian_feature')
                    ->info('The feature of phil/guardian-consent a guardian consents to for matchmaking.')
                    ->cannotBeEmpty()
                    ->defaultValue('matchmaking')
                ->end()
                ->integerNode('adult_age')
                    ->info('With "adults_only", the youngest age that takes part: 18 to 120.')
                    ->min(18)
                    ->max(KindPolicy::MAX_AGE)
                    ->defaultValue(18)
                ->end()
                ->enumNode('default_acceptance')
                    ->info('How a search whose author chose no mode takes its responses: "application", the author accepts or declines each before its deadline, or "instant", a response introduces the members at once.')
                    ->values(array_map(static fn (AcceptanceMode $mode): string => $mode->value, AcceptanceMode::cases()))
                    ->defaultValue(AcceptanceMode::Application->value)
                ->end()
                ->integerNode('answer_days')
                    ->info('How many days an author has to answer an application before it lapses: 1 to 30.')
                    ->min(1)
                    ->max(MatchmakingTerms::MAX_ANSWER_DAYS)
                    ->defaultValue(MatchmakingTerms::DEFAULT_ANSWER_DAYS)
                ->end()
                ->booleanNode('response_time')
                    ->info("Shows how long an author usually takes to answer, for the members who turned it on in the application's ResponseTimeOptIns service.")
                    ->defaultFalse()
                ->end()
                ->scalarNode('contact_secret')
                    ->info('The secret that signs the QR codes offering a contact, at least 16 bytes.')
                    ->cannotBeEmpty()
                    ->defaultValue('%kernel.secret%')
                ->end()
                ->scalarNode('contact_url')
                    ->info("The page of the application that reads a scanned code, which the QR code opens: an absolute path, or an http(s) address so that a phone's camera opens it.")
                    ->defaultValue('/matchmaking/contact')
                    ->validate()->ifTrue(static fn (mixed $url): bool => !\is_string($url) || \strlen($url) > ContactCodeSigner::MAX_URL_LENGTH || 1 !== preg_match(ContactCodeSigner::URL_PATTERN, $url))->thenInvalid('A contact address is an absolute path or an http(s) address of at most 255 bytes, without query nor fragment; %s is not.')->end()
                ->end()
                ->integerNode('contact_code_minutes')
                    ->info('How long a QR code offering a contact works: 1 to 1 440 minutes.')
                    ->min(1)
                    ->max(ContactCards::MAX_CODE_MINUTES)
                    ->defaultValue(15)
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_matchmaking.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        // Built now rather than by the container, so that a bound out of range fails the configuration, not a request.
        $policy = KindPolicy::of(
            ListingKind::of($config['kind']),
            $config['lifetime_days'],
            $config['reminder_days'],
            $config['extension_days'],
            $config['max_extensions'],
            Moderation::from($config['moderation']),
            $config['reports_to_hide'],
            $config['minimum_age'],
            true,
            $config['max_open_responses'],
        );
        $builder->setParameter('phil_matchmaking.kind', $policy->kind->value);

        $services = $container->services();

        $this->store($config, $container);

        $services->set('phil_matchmaking.kind', ListingKind::class)
            ->factory([ListingKind::class, 'of'])
            ->args([$policy->kind->value]);
        $services->set('phil_matchmaking.policy', KindPolicy::class)
            ->factory([KindPolicy::class, 'of'])
            ->args([
                new Reference('phil_matchmaking.kind'),
                $policy->lifetimeDays,
                $policy->reminderDays,
                $policy->extensionDays,
                $policy->maxExtensions,
                $policy->moderation,
                $policy->reportsToHide,
                $policy->minimumAge,
                $policy->acceptsResponses,
                $policy->maxOpenResponses,
            ]);
        $services->set('phil_matchmaking.policies', KindPolicies::class)
            ->args([[new Reference('phil_matchmaking.policy')]]);
        $services->set('phil_matchmaking.responder', Responder::class)
            ->args([
                new Reference('phil_matchmaking.policies'),
                new Reference(BlockList::class),
                new Reference(MemberAges::class),
                new Reference(ResponseStore::class),
                new Reference(ClockInterface::class),
            ]);

        if ('adults_only' === $config['participation']) {
            $services->set(AdultsOnlyParticipation::class)
                ->args([new Reference(MemberAges::class), $config['adult_age'], new Reference(ClockInterface::class)]);
            $services->alias(Participation::class, AdultsOnlyParticipation::class);
        } else {
            $services->set('phil_matchmaking.guardian_feature', Feature::class)
                ->args([new Feature($config['guardian_feature'])->name]);
            $services->set(GuardianConsentParticipation::class)
                ->args([new Reference(GuardianConsent::class), new Reference('phil_matchmaking.guardian_feature')]);
            $services->alias(Participation::class, GuardianConsentParticipation::class);
        }

        $services->set('phil_matchmaking.terms', MatchmakingTerms::class)
            ->args([AcceptanceMode::from($config['default_acceptance']), $config['answer_days']]);
        $services->set(Matchmaking::class)
            ->args([
                new Reference(PartnerListings::class),
                new Reference('phil_matchmaking.policy'),
                new Reference('phil_matchmaking.responder'),
                new Reference(Participation::class),
                new Reference(BlockList::class),
                new Reference(MemberAges::class),
                new Reference(EventDispatcherInterface::class),
                new Reference(ClockInterface::class),
                new Reference('phil_matchmaking.terms'),
                $config['response_time'] ? new Reference(ResponseTimeOptIns::class) : null,
                new Reference(ResponseRecords::class),
            ])
            ->public();
        $services->set('phil_matchmaking.contact_codes', ContactCodeSigner::class)
            ->args([$config['contact_secret'], $config['contact_url'], new Reference(ClockInterface::class)]);
        $services->set(ContactCards::class)
            ->args([
                new Reference(ContactExchanges::class),
                new Reference(Participation::class),
                new Reference(BlockList::class),
                new Reference(EventDispatcherInterface::class),
                new Reference(ClockInterface::class),
                new Reference('phil_matchmaking.contact_codes'),
                $config['contact_code_minutes'],
            ])
            ->public();
        $services->set(SweepCommand::class)
            ->args([new Reference(Matchmaking::class)])
            ->tag('console.command', ['command' => 'phil:matchmaking:sweep', 'description' => 'Expires the searches for partners past their expiry, reminds their authors before and lets overdue applications lapse']);
    }

    /**
     * @param Config $config
     */
    private function store(array $config, ContainerConfigurator $container): void
    {
        match ($config['store']) {
            'memory' => $this->memoryStore($container),
            'doctrine' => $this->doctrineStore($config['connection'], $config['table_prefix'], $container),
            default => null,
        };
    }

    private function memoryStore(ContainerConfigurator $container): void
    {
        $services = $container->services();
        $services->set(InMemoryPartnerListings::class)->tag('kernel.reset', ['method' => 'reset']);
        $services->set(InMemoryResponses::class)->tag('kernel.reset', ['method' => 'reset']);
        $services->set(InMemoryContactExchanges::class)->tag('kernel.reset', ['method' => 'reset']);
        $services->alias(PartnerListings::class, InMemoryPartnerListings::class)->public();
        $services->alias(ResponseRecords::class, InMemoryPartnerListings::class)->public();
        $services->alias(ResponseStore::class, InMemoryResponses::class)->public();
        $services->alias(ContactExchanges::class, InMemoryContactExchanges::class)->public();
    }

    private function doctrineStore(string $connectionName, string $prefix, ContainerConfigurator $container): void
    {
        $services = $container->services();
        $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $connectionName));
        $services->set(DbalPartnerListings::class)->args([$connection, $prefix]);
        $services->set(DbalResponseRecords::class)->args([$connection, $prefix]);
        $services->set(DbalResponses::class)->args([$connection, $prefix]);
        $services->set(DbalContactExchanges::class)->args([$connection, $prefix]);
        $services->alias(PartnerListings::class, DbalPartnerListings::class)->public();
        $services->alias(ResponseRecords::class, DbalResponseRecords::class)->public();
        $services->alias(ResponseStore::class, DbalResponses::class)->public();
        $services->alias(ContactExchanges::class, DbalContactExchanges::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(MatchmakingSchemaListener::class)
                ->args([$connection, $prefix])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connectionName]);
        }
    }
}
