<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit;

use Override;
use Phil\GuardianConsent\Contract\GuardianLink;
use Phil\GuardianConsent\Contract\MinorStore;
use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\Contract\ProofStore;
use Phil\GuardianConsent\Contract\RequestStore;
use Phil\GuardianConsent\Contract\SubjectRights;
use Phil\GuardianConsent\Contract\Transactions;
use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\GuardianConsentRights;
use Phil\GuardianConsent\Jurisdictions;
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
use Phil\GuardianConsentBundle\PhilGuardianConsentBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilGuardianConsentBundle::class)]
final class PhilGuardianConsentBundleTest extends TestCase
{
    private const array MINIMAL = [
        'token_keys' => ['a key of the confirmation tokens, long enough'],
        'guardian_key' => 'a key of the guardians, long enough for the test',
        'features' => ['messages' => 'Private messages', 'public-profile' => 'Public profile'],
        'notice' => ['version' => '2026-01'],
        'mailer' => ['from' => 'no-reply@example.org'],
    ];

    public function testTheAlias(): void
    {
        self::assertSame('phil_guardian_consent', $this->extension()->getAlias());
    }

    public function testTheOrmMapsTheModelsOfTheDomain(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        // What DoctrineBundle registers, without its configuration, which only the prepended mapping is read from.
        $container->registerExtension(new class extends Extension {
            #[Override]
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            #[Override]
            public function getAlias(): string
            {
                return 'doctrine';
            }
        });
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilGuardianConsentBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\GuardianConsentBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([self::MINIMAL]);
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        $consent = $container->getDefinition(GuardianConsent::class);

        self::assertTrue($consent->isPublic());
        self::assertEquals([
            '$minors' => new Reference(MinorStore::class),
            '$requests' => new Reference(RequestStore::class),
            '$proofs' => new Reference(ProofStore::class),
            '$notifier' => new Reference(Notifier::class),
            '$hasher' => new Reference(TokenHasher::class),
            '$clock' => new Reference('clock'),
            '$jurisdictions' => new Reference(Jurisdictions::class),
            '$events' => new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            '$link' => new Reference(GuardianLink::class),
            '$requestLifetimeDays' => 7,
            '$retentionDays' => 30,
            '$transactions' => new Reference(Transactions::class),
        ], $consent->getArguments());

        self::assertSame(['a key of the confirmation tokens, long enough'], $container->getDefinition(TokenHasher::class)->getArguments());
        self::assertSame([ConfiguredJurisdictions::class, 'from'], $container->getDefinition(Jurisdictions::class)->getFactory());
        self::assertSame(['CA-QC', []], $container->getDefinition(Jurisdictions::class)->getArguments());
        self::assertSame([['messages' => 'Private messages', 'public-profile' => 'Public profile']], $container->getDefinition(FeatureCatalog::class)->getArguments());
        self::assertSame(['2026-01'], $container->getDefinition(NoticeVersion::class)->getArguments());
        self::assertSame(['a key of the guardians, long enough for the test'], $container->getDefinition(KeyedGuardianIdentifiers::class)->getArguments());
        self::assertEquals([new Reference('twig'), Pages::DEFAULT_LAYOUT, null, '2026-01'], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals([new Reference('security.csrf.token_manager')], $container->getDefinition(FormGuard::class)->getArguments());
        self::assertEquals([new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(TokenCurrentMember::class)->getArguments());

        foreach ([
            MinorStore::class => DoctrineMinorStore::class,
            RequestStore::class => DoctrineRequestStore::class,
            ProofStore::class => DoctrineProofStore::class,
            Transactions::class => DoctrineTransactions::class,
            GuardianIdentifiers::class => KeyedGuardianIdentifiers::class,
            GuardianLink::class => NoGuardianLink::class,
            MemberDirectory::class => NoMemberDirectory::class,
            CurrentMember::class => TokenCurrentMember::class,
            Notifier::class => MailerNotifier::class,
            SubjectRights::class => GuardianConsentRights::class,
        ] as $alias => $service) {
            self::assertSame($service, (string) $container->getAlias($alias), $alias);
            self::assertTrue($container->hasDefinition($service), $service);
        }

        self::assertTrue($container->getAlias(SubjectRights::class)->isPublic());

        foreach ([DoctrineMinorStore::class, DoctrineRequestStore::class, DoctrineProofStore::class, DoctrineTransactions::class] as $store) {
            self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition($store)->getArguments(), $store);
        }

        self::assertEquals([new Reference(MinorStore::class), new Reference(RequestStore::class), new Reference(ProofStore::class)], $container->getDefinition(GuardianConsentRights::class)->getArguments());
    }

    public function testTheMessagesGoThroughTheMailersTransports(): void
    {
        self::assertEquals([
            new Reference('mailer.transports'),
            new Reference('twig'),
            new Reference('router'),
            new Reference(FeatureCatalog::class),
            new Reference(MemberDirectory::class),
            'no-reply@example.org',
            new Reference(LinkOrigin::class),
        ], $this->load([self::MINIMAL])->getDefinition(MailerNotifier::class)->getArguments());
    }

    public function testTheLinksTakeTheOriginOfTheConfiguration(): void
    {
        $container = $this->load([self::MINIMAL]);
        self::assertNull($container->getParameter(LinkOrigin::PARAMETER));
        self::assertSame(['%'.LinkOrigin::PARAMETER.'%', '%kernel.debug%'], $container->getDefinition(LinkOrigin::class)->getArguments());

        $configured = $this->load([[...self::MINIMAL, 'mailer' => ['from' => 'no-reply@example.org', 'public_origin' => 'https://example.org']]]);
        self::assertSame('https://example.org', $configured->getParameter(LinkOrigin::PARAMETER));

        $config = self::MINIMAL;
        unset($config['mailer']);
        $own = $this->load([[...$config, 'notifier' => 'app.notifier']]);
        self::assertFalse($own->hasParameter(LinkOrigin::PARAMETER));
        self::assertFalse($own->hasDefinition(LinkOrigin::class));
    }

    public function testThePagesTheCommandAndThePrivacyModuleAreRegistered(): void
    {
        $container = $this->load([self::MINIMAL]);

        $member = $container->getDefinition(MemberController::class);
        self::assertTrue($member->isPublic());
        self::assertTrue($member->hasTag('controller.service_arguments'));
        self::assertEquals([
            new Reference(GuardianConsent::class),
            new Reference(FeatureCatalog::class),
            new Reference(NoticeVersion::class),
            new Reference(CurrentMember::class),
            new Reference(GuardianIdentifiers::class),
            new Reference(FormGuard::class),
            new Reference(Pages::class),
            new Reference('router'),
        ], $member->getArguments());

        $confirmation = $container->getDefinition(ConfirmationController::class);
        self::assertTrue($confirmation->isPublic());
        self::assertTrue($confirmation->hasTag('controller.service_arguments'));
        self::assertEquals([new Reference(GuardianConsent::class), new Reference(FeatureCatalog::class), new Reference(MemberDirectory::class), new Reference(Pages::class)], $confirmation->getArguments());

        self::assertTrue($container->getDefinition(SweepCommand::class)->hasTag('console.command'));
        self::assertEquals([new Reference(GuardianConsent::class)], $container->getDefinition(SweepCommand::class)->getArguments());

        $privacy = $container->getDefinition(GuardianConsentPrivacy::class);
        self::assertTrue($privacy->hasTag('phil_privacy.exporter'));
        self::assertTrue($privacy->hasTag('phil_privacy.eraser'));
        self::assertEquals([new Reference(SubjectRights::class), new Reference(GuardianIdentifiers::class), new Reference(Transactions::class)], $privacy->getArguments());
    }

    public function testTheApplicationNamesItsOwnServices(): void
    {
        $config = self::MINIMAL;
        unset($config['mailer']);
        $container = $this->load([[
            ...$config,
            'notifier' => 'app.notifier',
            'guardian_link' => 'app.guardian_link',
            'member_directory' => 'app.members',
            'current_member' => 'app.current_member',
            'layout' => 'base.html.twig',
            'notice' => ['version' => '2026-02', 'url' => 'https://example.org/privacy'],
            'request_lifetime_days' => 3,
            'retention_days' => 0,
            'default_jurisdiction' => 'FR',
            'jurisdictions' => ['FR' => ['consent_age' => 15, 'majority_age' => 18, 'time_zone' => 'Europe/Paris', 'leap_day' => 'february-28'], 'CA-QC' => ['consent_age' => 14, 'majority_age' => 18, 'time_zone' => 'America/Toronto']],
        ]]);

        self::assertSame('app.notifier', (string) $container->getAlias(Notifier::class));
        self::assertSame('app.guardian_link', (string) $container->getAlias(GuardianLink::class));
        self::assertSame('app.members', (string) $container->getAlias(MemberDirectory::class));
        self::assertSame('app.current_member', (string) $container->getAlias(CurrentMember::class));
        self::assertFalse($container->hasDefinition(MailerNotifier::class));
        self::assertEquals([new Reference('twig'), 'base.html.twig', 'https://example.org/privacy', '2026-02'], $container->getDefinition(Pages::class)->getArguments());
        self::assertSame(3, $container->getDefinition(GuardianConsent::class)->getArgument('$requestLifetimeDays'));
        self::assertSame(0, $container->getDefinition(GuardianConsent::class)->getArgument('$retentionDays'));
        self::assertSame([
            'FR',
            [
                'FR' => ['consent_age' => 15, 'majority_age' => 18, 'time_zone' => 'Europe/Paris', 'leap_day' => 'february-28'],
                'CA-QC' => ['consent_age' => 14, 'majority_age' => 18, 'time_zone' => 'America/Toronto', 'leap_day' => 'march-1'],
            ],
        ], $container->getDefinition(Jurisdictions::class)->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function boundaries(): iterable
    {
        yield 'a request answered for one day' => [['request_lifetime_days' => 1]];
        yield 'a request answered for thirty days' => [['request_lifetime_days' => 30]];
        yield 'a request erased as it expires' => [['retention_days' => 0]];
        yield 'a request kept a year' => [['retention_days' => 365]];
        yield 'both notifiers' => [['notifier' => 'app.notifier']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('boundaries')]
    public function testTheBoundariesAreAccepted(array $config): void
    {
        self::assertTrue($this->load([[...self::MINIMAL, ...$config]])->hasDefinition(GuardianConsent::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function beyondTheBoundaries(): iterable
    {
        yield 'no key of the tokens' => [['token_keys' => []]];
        yield 'no key of the guardians' => [['guardian_key' => '']];
        yield 'no feature' => [['features' => []]];
        yield 'a feature without a label' => [['features' => ['messages' => '']]];
        yield 'no version of the text' => [['notice' => ['version' => '']]];
        yield 'a text without its version' => [['notice' => ['url' => 'https://example.org/privacy']]];
        yield 'a request answered for no day' => [['request_lifetime_days' => 0]];
        yield 'a request answered for thirty-one days' => [['request_lifetime_days' => 31]];
        yield 'a request kept before it expires' => [['retention_days' => -1]];
        yield 'a request kept more than a year' => [['retention_days' => 366]];
        yield 'a leap day of another rule' => [['jurisdictions' => ['FR' => ['consent_age' => 15, 'majority_age' => 18, 'time_zone' => 'Europe/Paris', 'leap_day' => 'march-2']]]];
        yield 'a jurisdiction without its time zone' => [['jurisdictions' => ['FR' => ['consent_age' => 15, 'majority_age' => 18, 'time_zone' => '']]]];
        yield 'a jurisdiction without any time zone' => [['jurisdictions' => ['FR' => ['consent_age' => 15, 'majority_age' => 18]]]];
        yield 'a jurisdiction without its age of consent' => [['jurisdictions' => ['FR' => ['majority_age' => 18, 'time_zone' => 'Europe/Paris']]]];
        yield 'a jurisdiction without its age of majority' => [['jurisdictions' => ['FR' => ['consent_age' => 15, 'time_zone' => 'Europe/Paris']]]];
        yield 'a mailer without its sender' => [['mailer' => ['from' => '']]];
        yield 'a mailer without any sender' => [['mailer' => []]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('beyondTheBoundaries')]
    public function testBeyondTheBoundariesTheContainerDoesNotBuild(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([[...self::MINIMAL, ...$config]]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function requiredKeys(): iterable
    {
        yield 'the keys of the tokens' => ['token_keys'];
        yield 'the key of the guardians' => ['guardian_key'];
        yield 'the features' => ['features'];
        yield 'the text' => ['notice'];
    }

    #[DataProvider('requiredKeys')]
    public function testAKeyIsRequired(string $key): void
    {
        $config = self::MINIMAL;
        unset($config[$key]);

        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testANotifierIsRequired(): void
    {
        $config = self::MINIMAL;
        unset($config['mailer']);

        $this->expectExceptionObject(new InvalidConfigurationException('Invalid configuration for path "phil_guardian_consent": A notifier sends the confirmation: set phil_guardian_consent.mailer.from, or phil_guardian_consent.notifier.'));

        $this->load([$config]);
    }

    public function testAVersionOfTheTextTheLibraryRefusesStopsTheBuild(): void
    {
        $this->expectException(InvalidConsent::class);

        $this->load([[...self::MINIMAL, 'notice' => ['version' => 'version 1']]]);
    }

    public function testAFeatureTheLibraryRefusesStopsTheBuild(): void
    {
        $this->expectException(InvalidConfiguration::class);

        $this->load([[...self::MINIMAL, 'features' => ['Messages' => 'Private messages']]]);
    }

    public function testAJurisdictionTheLibraryRefusesStopsTheBuild(): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('The default jurisdiction "FR" is not one of those configured.'));

        $this->load([[...self::MINIMAL, 'default_jurisdiction' => 'FR']]);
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
        $extension = new PhilGuardianConsentBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
