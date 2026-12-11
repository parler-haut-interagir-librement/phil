<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit;

use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\Memory\InMemoryMinorStore;
use Phil\GuardianConsent\Memory\InMemoryProofStore;
use Phil\GuardianConsent\Memory\InMemoryRequestStore;
use Phil\GuardianConsent\TokenHasher;
use Phil\Listings\Contract\BlockList;
use Phil\Listings\Contract\MemberAges;
use Phil\Listings\Contract\ResponseStore;
use Phil\Listings\Criteria;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Moderation;
use Phil\Listings\Title;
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
use Phil\MatchmakingBundle\PhilMatchmakingBundle;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\Members;
use Phil\MatchmakingBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilMatchmakingBundle::class)]
#[UsesClass(Matchmaking::class)]
#[UsesClass(ContactCards::class)]
#[UsesClass(ContactCodeSigner::class)]
#[UsesClass(MatchmakingTerms::class)]
#[UsesClass(InMemoryContactExchanges::class)]
#[UsesClass(InMemoryPartnerListings::class)]
#[UsesClass(InMemoryResponses::class)]
#[UsesClass(AdultsOnlyParticipation::class)]
#[UsesClass(GuardianConsentParticipation::class)]
final class PhilMatchmakingBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_matchmaking.enabled'));
        self::assertSame('partners', $container->getParameter('phil_matchmaking.kind'));
        self::assertTrue($container->hasDefinition(Matchmaking::class));
        self::assertTrue($container->hasDefinition(SweepCommand::class));
        self::assertSame(GuardianConsentParticipation::class, (string) $container->getAlias(Participation::class));
        self::assertFalse($container->hasAlias(PartnerListings::class), 'The application gives the store by default.');
        self::assertSame(
            [30, 3, 30, 3, Moderation::AfterPublication, 3, null, true, 100],
            \array_slice($container->getDefinition('phil_matchmaking.policy')->getArguments(), 1),
        );
        self::assertEquals([new Reference(Matchmaking::class)], $container->getDefinition(SweepCommand::class)->getArguments());
        self::assertEquals(
            [AcceptanceMode::Application, 7],
            $container->getDefinition('phil_matchmaking.terms')->getArguments(),
        );
        self::assertEquals(new Reference('phil_matchmaking.terms'), $container->getDefinition(Matchmaking::class)->getArgument(8));
        self::assertNull($container->getDefinition(Matchmaking::class)->getArgument(9), 'No response time unless the site turns it on.');
        self::assertEquals(new Reference(ResponseRecords::class), $container->getDefinition(Matchmaking::class)->getArgument(10));
        self::assertEquals(
            [new Reference(ContactExchanges::class), new Reference(Participation::class), new Reference(BlockList::class), new Reference(EventDispatcherInterface::class), new Reference(ClockInterface::class), new Reference('phil_matchmaking.contact_codes'), 15],
            $container->getDefinition(ContactCards::class)->getArguments(),
        );
        self::assertEquals(
            ['%kernel.secret%', '/matchmaking/contact', new Reference(ClockInterface::class)],
            $container->getDefinition('phil_matchmaking.contact_codes')->getArguments(),
        );
        self::assertTrue($container->getDefinition(ContactCards::class)->isPublic());
        self::assertFalse($container->hasAlias(ContactExchanges::class));
        self::assertSame([['command' => 'phil:matchmaking:sweep', 'description' => 'Expires the searches for partners past their expiry, reminds their authors before and lets overdue applications lapse']], $container->getDefinition(SweepCommand::class)->getTag('console.command'));
    }

    public function testTheTermsResponseTimeAndContactCodesAreConfigured(): void
    {
        $container = $this->load([[
            'default_acceptance' => 'instant',
            'answer_days' => 30,
            'response_time' => true,
            'contact_secret' => 'another secret of enough bytes',
            'contact_url' => 'https://example.com/contact',
            'contact_code_minutes' => 1440,
        ]]);

        self::assertEquals([AcceptanceMode::Instant, 30], $container->getDefinition('phil_matchmaking.terms')->getArguments());
        self::assertEquals(new Reference(ResponseTimeOptIns::class), $container->getDefinition(Matchmaking::class)->getArgument(9));
        self::assertSame('another secret of enough bytes', $container->getDefinition('phil_matchmaking.contact_codes')->getArgument(0));
        self::assertSame('https://example.com/contact', $container->getDefinition('phil_matchmaking.contact_codes')->getArgument(1));
        self::assertSame(1440, $container->getDefinition(ContactCards::class)->getArgument(6));
        self::assertSame(1, $this->load([['answer_days' => 1, 'contact_code_minutes' => 1]])->getDefinition('phil_matchmaking.terms')->getArgument(1));
        self::assertSame(1, $this->load([['contact_code_minutes' => 1]])->getDefinition(ContactCards::class)->getArgument(6));
        $longest = '/'.str_repeat('a', 254);
        self::assertSame($longest, $this->load([['contact_url' => $longest]])->getDefinition('phil_matchmaking.contact_codes')->getArgument(1));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function outOfBounds(): iterable
    {
        yield 'no answer day' => [['answer_days' => 0]];
        yield 'answer days past a month' => [['answer_days' => 31]];
        yield 'a code of no minute' => [['contact_code_minutes' => 0]];
        yield 'a code past a day' => [['contact_code_minutes' => 1441]];
        yield 'an unknown acceptance' => [['default_acceptance' => 'maybe']];
        yield 'an empty secret' => [['contact_secret' => '']];
        yield 'a contact address with a query' => [['contact_url' => '/contact?scan=1']];
        yield 'a contact address that is not a path' => [['contact_url' => 'contact']];
        yield 'a contact address past 255 bytes' => [['contact_url' => '/'.str_repeat('a', 255)]];
        yield 'a contact address that is not text' => [['contact_url' => 12]];
        yield 'an unknown store' => [['store' => 'files']];
        yield 'a table prefix with a capital' => [['table_prefix' => 'Phil_']];
        yield 'a table prefix that is not text' => [['table_prefix' => 12]];
        yield 'an empty connection' => [['connection' => '']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('outOfBounds')]
    public function testTheNewSettingsAreBounded(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheStoreAndParticipationMayBeNamedExplicitly(): void
    {
        $container = $this->load([['store' => 'service', 'participation' => 'guardian_consent']]);

        self::assertFalse($container->hasAlias(PartnerListings::class));
        self::assertSame(GuardianConsentParticipation::class, (string) $container->getAlias(Participation::class));
    }

    public function testTheDoctrineStoreKeepsEverythingInFourTablesOfTheDefaultConnection(): void
    {
        $container = $this->load([['store' => 'doctrine']]);
        $connection = new Reference('doctrine.dbal.default_connection');

        foreach ([
            PartnerListings::class => DbalPartnerListings::class,
            ResponseRecords::class => DbalResponseRecords::class,
            ResponseStore::class => DbalResponses::class,
            ContactExchanges::class => DbalContactExchanges::class,
        ] as $contract => $store) {
            self::assertSame($store, (string) $container->getAlias($contract));
            self::assertTrue($container->getAlias($contract)->isPublic());
            self::assertEquals([$connection, 'phil_matchmaking_'], $container->getDefinition($store)->getArguments());
        }

        self::assertEquals([$connection, 'phil_matchmaking_'], $container->getDefinition(MatchmakingSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(MatchmakingSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(MatchmakingTables::DEFAULT_PREFIX, 'phil_matchmaking_');
    }

    public function testTheDoctrineStoreTakesItsConnectionAndPrefix(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'matchmaking', 'table_prefix' => 'app_partners_']]);
        $connection = new Reference('doctrine.dbal.matchmaking_connection');

        self::assertEquals([$connection, 'app_partners_'], $container->getDefinition(DbalPartnerListings::class)->getArguments());
        self::assertEquals([$connection, 'app_partners_'], $container->getDefinition(MatchmakingSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'matchmaking']], $container->getDefinition(MatchmakingSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheMemoryAndServiceStoresAddNoTable(): void
    {
        self::assertFalse($this->load([['store' => 'memory']])->hasDefinition(MatchmakingSchemaListener::class));
        self::assertFalse($this->load([['store' => 'memory']])->hasDefinition(DbalPartnerListings::class));
        self::assertFalse($this->load([])->hasDefinition(MatchmakingSchemaListener::class));
        self::assertFalse($this->load([])->hasAlias(ResponseRecords::class));
    }

    public function testTheAdultAgeIsEighteenByDefault(): void
    {
        $container = $this->load([['participation' => 'adults_only']]);

        self::assertSame(18, $container->getDefinition(AdultsOnlyParticipation::class)->getArgument(1));
        self::assertSame(18, $this->load([['participation' => 'adults_only', 'adult_age' => 18]])->getDefinition(AdultsOnlyParticipation::class)->getArgument(1));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_matchmaking.enabled'));
        self::assertFalse($container->hasDefinition(Matchmaking::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_matchmaking', $this->extension()->getAlias());
    }

    public function testTheServicesResolveOnTheApplicationsServicesWithAGuardianConsent(): void
    {
        $container = $this->load([[
            'kind' => 'game-partners',
            'store' => 'memory',
            'lifetime_days' => 14,
            'reminder_days' => 2,
            'extension_days' => 7,
            'max_extensions' => 1,
            'moderation' => 'before_publication',
            'reports_to_hide' => 5,
            'minimum_age' => 13,
            'max_open_responses' => 20,
        ]]);
        $policy = $container->getDefinition('phil_matchmaking.policy')->getArguments();
        $kindPolicies = $container->getDefinition('phil_matchmaking.policies')->getArguments();
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryPartnerListings::class)->getTag('kernel.reset'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryResponses::class)->getTag('kernel.reset'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryContactExchanges::class)->getTag('kernel.reset'));
        $clock = new MockClock();
        $this->give($container, $clock);
        $container->set(GuardianConsent::class, new GuardianConsent(new InMemoryMinorStore(), new InMemoryRequestStore(), new InMemoryProofStore(), self::createStub(Notifier::class), new TokenHasher('a key of thirty-two bytes, or so'), $clock));
        $container->compile(true);

        $matchmaking = $container->get(Matchmaking::class);
        self::assertInstanceOf(Matchmaking::class, $matchmaking);
        $matchmaking->draft(ListingId::of('L-1'), MemberId::of('ann'), Title::of('Players wanted'), Criteria::of(), Location::online());
        self::assertSame(ListingStatus::PendingReview, $matchmaking->submit(ListingId::of('L-1'))->status);
        self::assertInstanceOf(InMemoryPartnerListings::class, $container->get(PartnerListings::class));
        self::assertInstanceOf(InMemoryResponses::class, $container->get(ResponseStore::class));
        self::assertInstanceOf(InMemoryContactExchanges::class, $container->get(ContactExchanges::class));
        $cards = $container->get(ContactCards::class);
        self::assertInstanceOf(ContactCards::class, $cards);
        self::assertStringStartsWith('/matchmaking/contact?_expiration=', $cards->offer(MemberId::of('ann')));
        self::assertSame($container->get(PartnerListings::class), $container->get(ResponseRecords::class));
        self::assertSame(AcceptanceMode::Application, $matchmaking->acceptanceOf(ListingId::of('L-1')));
        self::assertSame('game-partners', $container->getParameter('phil_matchmaking.kind'));
        self::assertSame([14, 2, 7, 1, Moderation::BeforePublication, 5, 13, true, 20], \array_slice($policy, 1));
        self::assertEquals([[new Reference('phil_matchmaking.policy')]], $kindPolicies);
    }

    public function testASiteForAdultsOnlyNeedsNoGuardianConsent(): void
    {
        $container = $this->load([['store' => 'memory', 'participation' => 'adults_only', 'adult_age' => 21]]);

        self::assertSame(AdultsOnlyParticipation::class, (string) $container->getAlias(Participation::class));
        self::assertSame(21, $container->getDefinition(AdultsOnlyParticipation::class)->getArgument(1));

        $this->give($container, new MockClock());
        $container->compile(true);

        self::assertInstanceOf(Matchmaking::class, $container->get(Matchmaking::class));
    }

    public function testTheAdultAgeIsAtLeastEighteen(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['participation' => 'adults_only', 'adult_age' => 17]]);
    }

    public function testABoundOutOfRangeFailsTheConfiguration(): void
    {
        $this->expectException(InvalidListing::class);

        $this->load([['lifetime_days' => 0]]);
    }

    public function testTheGuardianFeatureIsAFeatureName(): void
    {
        $this->expectException(InvalidConsent::class);

        $this->load([['guardian_feature' => 'Not a feature']]);
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.secret', 'the secret of the kernel, long enough');
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function give(ContainerBuilder $container, ClockInterface $clock): void
    {
        $members = new Members();
        $container->set(BlockList::class, $members);
        $container->set(MemberAges::class, $members);
        $container->set(EventDispatcherInterface::class, new RecordingEvents());
        $container->set(ClockInterface::class, $clock);
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilMatchmakingBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
