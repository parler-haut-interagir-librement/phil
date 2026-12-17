<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit;

use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\PhilOrganizationsBundle;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Phil\VerificationMarks\Contract\VerificationMarksStoreInterface;
use Phil\VerificationMarks\Contract\VerifierPolicyInterface;
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface;
use Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface;
use Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface;
use Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface;
use Phil\VerificationMarksBundle\Application\Message\RecheckMarks;
use Phil\VerificationMarksBundle\Infrastructure\Console\RecheckCommand;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\VerificationMarksServices;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksSchemaListener;
use Phil\VerificationMarksBundle\Infrastructure\Http\Access;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksController;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard;
use Phil\VerificationMarksBundle\Infrastructure\Http\Pages;
use Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController;
use Phil\VerificationMarksBundle\Infrastructure\Messenger\RecheckMarksHandler;
use Phil\VerificationMarksBundle\Infrastructure\Organizations\OrganizationsBundleNames;
use Phil\VerificationMarksBundle\Infrastructure\Privacy\VerificationMarksPrivacy;
use Phil\VerificationMarksBundle\Infrastructure\Proof\DnsGetRecordTxt;
use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;
use Phil\VerificationMarksBundle\Infrastructure\Proof\SafeProofReader;
use Phil\VerificationMarksBundle\Infrastructure\Routing\RouteProfileAddresses;
use Phil\VerificationMarksBundle\Infrastructure\Scheduler\VerificationMarksSchedule;
use Phil\VerificationMarksBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\VerificationMarksBundle\Infrastructure\Twig\VerificationMarksExtension;
use Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument;
use Phil\VerificationMarksBundle\PhilVerificationMarksBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilVerificationMarksBundle::class)]
#[CoversClass(VerificationMarksServices::class)]
final class PhilVerificationMarksBundleTest extends TestCase
{
    private const array TWIG = ['TwigBundle' => TwigBundle::class];

    private const array ORGANIZATIONS = ['PhilOrganizationsBundle' => PhilOrganizationsBundle::class];

    private const string TOKEN = '0123456789abcdef0123456789abcdef';

    private const string OTHER_TOKEN = 'fedcba9876543210fedcba9876543210';

    public function testTheAlias(): void
    {
        self::assertSame('phil_verification_marks', $this->extension()->getAlias());
    }

    public function testTheBuildAddsTheRequirements(): void
    {
        $container = new ContainerBuilder();
        new PhilVerificationMarksBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof RequirementsPass));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');
        $marks = new Reference(VerificationMarks::class);
        $checks = new Reference(ProofChecks::class);

        self::assertSame(DbalVerificationMarksStore::class, (string) $container->getAlias(VerificationMarksStoreInterface::class));
        self::assertTrue($container->getAlias(VerificationMarksStoreInterface::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(DbalVerificationMarksStore::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(VerificationMarksSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(VerificationMarksSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame([[], []], $container->getDefinition(NamedVerifiers::class)->getArguments());
        self::assertSame(NamedVerifiers::class, (string) $container->getAlias(VerifierPolicyInterface::class));
        self::assertTrue($container->getAlias(VerifierPolicyInterface::class)->isPublic());
        self::assertEquals([
            new Reference(VerificationMarksStoreInterface::class),
            new Reference('clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(VerifierPolicyInterface::class),
            'verification-mark',
        ], $container->getDefinition(VerificationMarks::class)->getArguments());
        self::assertTrue($container->getDefinition(VerificationMarks::class)->isPublic());
        self::assertEquals([
            new Reference('http_client', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Definition(Limits::class, [5.0, 10.0, 1_048_576, 3, 'PhilVerificationMarks/0.1']),
        ], $container->getDefinition(VerificationMarksServices::HTTP_CLIENT)->getArguments());
        self::assertSame(SafeHttpClient::class, $container->getDefinition(VerificationMarksServices::HTTP_CLIENT)->getClass());
        self::assertSame([['method' => 'reset']], $container->getDefinition(VerificationMarksServices::HTTP_CLIENT)->getTag('kernel.reset'));
        self::assertEquals([new Reference(VerificationMarksServices::HTTP_CLIENT)], $container->getDefinition(SafeProofReader::class)->getArguments());
        self::assertTrue($container->hasDefinition(DnsGetRecordTxt::class));
        self::assertSame(DnsGetRecordTxt::class, (string) $container->getAlias(TxtRecordsInterface::class));
        self::assertEquals([
            $marks,
            new Reference(VerificationMarksStoreInterface::class),
            new Reference(SafeProofReader::class),
            new Reference(TxtRecordsInterface::class),
            new Reference('clock'),
            'P30D',
            'P14D',
            100,
        ], $container->getDefinition(ProofChecks::class)->getArguments());
        self::assertTrue($container->getDefinition(ProofChecks::class)->isPublic());
        self::assertFalse($container->hasAlias(ProfileAddressesInterface::class));
        self::assertEquals([$checks], $container->getDefinition(RecheckMarksHandler::class)->getArguments());
        self::assertSame([['handles' => RecheckMarks::class]], $container->getDefinition(RecheckMarksHandler::class)->getTag('messenger.message_handler'));
        self::assertEquals([$checks], $container->getDefinition(RecheckCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:verification-marks:recheck', 'description' => 'Checks again the links and domains of the verification marks']], $container->getDefinition(RecheckCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(VerificationMarksSchedule::class));
        self::assertEquals([$marks, 'member'], $container->getDefinition(VerificationMarksPrivacy::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(VerificationMarksPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(VerificationMarksPrivacy::class)->getTag('phil_privacy.eraser'));
        self::assertFalse($container->hasDefinition(VerificationMarksExtension::class), 'The Twig functions need Twig.');
        self::assertFalse($container->hasDefinition(MarksController::class), 'The pages need Twig.');
    }

    public function testTheDoctrineStoreNamed(): void
    {
        self::assertSame(DbalVerificationMarksStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(VerificationMarksStoreInterface::class));
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryVerificationMarksStore::class, (string) $container->getAlias(VerificationMarksStoreInterface::class));
        self::assertTrue($container->getAlias(VerificationMarksStoreInterface::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryVerificationMarksStore::class));
        self::assertFalse($container->hasDefinition(DbalVerificationMarksStore::class));
        self::assertFalse($container->hasDefinition(VerificationMarksSchemaListener::class));
    }

    public function testTheConnectionThePolicyTheProofAndTheResolver(): void
    {
        $container = $this->load([['connection' => 'archive', 'policy' => 'app.policy', 'proof_name' => 'site-proof', 'dns' => ['resolver' => 'app.dns']]]);
        $connection = new Reference('doctrine.dbal.archive_connection');

        self::assertEquals([$connection], $container->getDefinition(DbalVerificationMarksStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'archive']], $container->getDefinition(VerificationMarksSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('app.policy', (string) $container->getAlias(VerifierPolicyInterface::class));
        self::assertFalse($container->hasDefinition(NamedVerifiers::class));
        self::assertSame('site-proof', $container->getDefinition(VerificationMarks::class)->getArgument(4));
        self::assertSame('app.dns', (string) $container->getAlias(TxtRecordsInterface::class));
        self::assertFalse($container->hasDefinition(DnsGetRecordTxt::class));
    }

    public function testTheVerifiersAndTheSpokespeople(): void
    {
        $container = $this->load([['verifiers' => ['verifier-1', 'vérif-é'], 'spokespeople' => ['organization:o-1' => ['member-1'], 'city:montréal' => ['member-2', 'member-3']]]]);

        self::assertSame([['verifier-1', 'vérif-é'], ['organization:o-1' => ['member-1'], 'city:montréal' => ['member-2', 'member-3']]], $container->getDefinition(NamedVerifiers::class)->getArguments());
    }

    public function testTheProfileByRoute(): void
    {
        $container = $this->load([['profile' => ['route' => 'app_profile', 'parameter' => 'handle']]]);

        self::assertEquals([new Reference('router'), 'app_profile', 'handle'], $container->getDefinition(RouteProfileAddresses::class)->getArguments());
        self::assertSame(RouteProfileAddresses::class, (string) $container->getAlias(ProfileAddressesInterface::class));
        self::assertSame('id', $this->load([['profile' => ['route' => 'app_profile']]])->getDefinition(RouteProfileAddresses::class)->getArgument(2));
    }

    public function testTheProfileByServiceComesFirst(): void
    {
        $container = $this->load([['profile' => ['service' => 'app.profiles', 'route' => 'app_profile']]]);

        self::assertSame('app.profiles', (string) $container->getAlias(ProfileAddressesInterface::class));
        self::assertFalse($container->hasDefinition(RouteProfileAddresses::class));
    }

    public function testTheLimitsOfTheReads(): void
    {
        $container = $this->load([['http' => ['timeout' => 2, 'max_duration' => 4.5, 'max_bytes' => 2048, 'max_redirects' => 0, 'user_agent' => 'Site (+https://example.org/bots)']]]);

        self::assertEquals(new Definition(Limits::class, [2.0, 4.5, 2048, 0, 'Site (+https://example.org/bots)']), $container->getDefinition(VerificationMarksServices::HTTP_CLIENT)->getArgument(1));
    }

    public function testTheRecheckItsPeriodGraceBatchAndSchedule(): void
    {
        $container = $this->load([['recheck' => ['after' => 'P7D', 'grace' => 'PT0S', 'batch' => 1000, 'schedule' => ['every' => '15 minutes', 'time' => '23:45']]]]);
        $checks = $container->getDefinition(ProofChecks::class);

        self::assertSame(['P7D', 'PT0S', 1000], [$checks->getArgument(5), $checks->getArgument(6), $checks->getArgument(7)]);
        self::assertSame(['15 minutes', '23:45'], $container->getDefinition(VerificationMarksSchedule::class)->getArguments());
        self::assertSame([['name' => 'phil_verification_marks']], $container->getDefinition(VerificationMarksSchedule::class)->getTag('scheduler.schedule_provider'));
        self::assertSame(['1 hour', '03:00'], $this->load([['recheck' => ['schedule' => true]]])->getDefinition(VerificationMarksSchedule::class)->getArguments());
    }

    public function testTheBoundsOfTheRecheckAreTaken(): void
    {
        foreach ([['PT1H', 'P90D', 1], ['P366D', 'PT0S', 1000]] as [$after, $grace, $batch]) {
            $checks = $this->load([['recheck' => ['after' => $after, 'grace' => $grace, 'batch' => $batch]]])->getDefinition(ProofChecks::class);

            self::assertSame([$after, $grace, $batch], [$checks->getArgument(5), $checks->getArgument(6), $checks->getArgument(7)]);
        }
    }

    public function testThePrivacyCanBeTurnedOff(): void
    {
        self::assertFalse($this->load([['privacy' => false]])->hasDefinition(VerificationMarksPrivacy::class));
    }

    public function testThePrivacyGivesTheSubjectType(): void
    {
        self::assertSame('author', $this->load([['subject_type' => 'author']])->getDefinition(VerificationMarksPrivacy::class)->getArgument(1));
    }

    public function testThePagesWithTwig(): void
    {
        $container = $this->load([], self::TWIG);
        $shared = [new Reference(Access::class), new Reference(MarksGuard::class), new Reference(Pages::class), new Reference('router')];
        $marks = new Reference(VerificationMarks::class);

        self::assertEquals([$marks, null], $container->getDefinition(VerificationMarksExtension::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(VerificationMarksExtension::class)->getTag('twig.attribute_extension'));
        self::assertSame([[]], $container->getDefinition(VerificationMarksExtension::class)->getTag('twig.runtime'));
        self::assertEquals([new Reference('security.token_storage')], $container->getDefinition(TokenMemberDirectory::class)->getArguments());
        self::assertSame(TokenMemberDirectory::class, (string) $container->getAlias(MemberDirectoryInterface::class));
        self::assertEquals([new Reference('security.csrf.token_manager')], $container->getDefinition(MarksGuard::class)->getArguments());
        self::assertEquals([new Reference(MemberDirectoryInterface::class), 'member'], $container->getDefinition(Access::class)->getArguments());
        self::assertEquals([new Reference('twig'), '@PhilVerificationMarks/layout.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals([
            $marks,
            new Reference(ProofChecks::class),
            new Reference(ProfileAddressesInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ...$shared,
        ], $container->getDefinition(MarksController::class)->getArguments());
        self::assertTrue($container->getDefinition(MarksController::class)->isPublic());
        self::assertEquals([$marks, ...$shared, new Reference('security.authorization_checker')], $container->getDefinition(VerifierController::class)->getArguments());
        self::assertTrue($container->getDefinition(VerifierController::class)->isPublic());
    }

    public function testTheTwigExtensionAloneTurnsThePagesOn(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'twig';
            }
        });
        $this->extension()->load([], $container);

        self::assertTrue($container->hasDefinition(MarksController::class));
    }

    public function testThePagesTheirOptions(): void
    {
        $container = $this->load([['members' => 'app.members', 'layout' => 'base.html.twig', 'subject_type' => 'author']], self::TWIG);

        self::assertFalse($container->hasDefinition(TokenMemberDirectory::class));
        self::assertSame('app.members', (string) $container->getAlias(MemberDirectoryInterface::class));
        self::assertSame('base.html.twig', $container->getDefinition(Pages::class)->getArgument(1));
        self::assertSame('author', $container->getDefinition(Access::class)->getArgument(1));
    }

    public function testThePagesCanBeTurnedOffAndTheFunctionsStay(): void
    {
        $container = $this->load([['pages' => false]], self::TWIG);

        self::assertFalse($container->hasDefinition(MarksController::class));
        self::assertFalse($container->hasDefinition(MarksGuard::class));
        self::assertTrue($container->hasDefinition(VerificationMarksExtension::class));
    }

    public function testThePagesNeedTwigAmongTheBundles(): void
    {
        self::assertFalse($this->load([], ['FrameworkBundle' => FrameworkBundle::class])->hasDefinition(MarksController::class));
    }

    public function testWithoutTheListOfBundlesThePagesWait(): void
    {
        $container = new ContainerBuilder();
        $this->extension()->load([], $container);

        self::assertFalse($container->hasDefinition(MarksController::class));
    }

    public function testTheProofFileIsOffByDefault(): void
    {
        self::assertFalse($this->load([])->hasDefinition(ProofFileDocument::class));
    }

    public function testTheProofFileOnTheNameOfTheProofs(): void
    {
        $container = $this->load([['proof_name' => 'site-proof', 'well_known' => ['tokens' => [self::TOKEN], 'hosts' => ['example.org' => [self::OTHER_TOKEN], 'xn--caf-dma.example' => [self::TOKEN]]]]]);
        $document = $container->getDefinition(ProofFileDocument::class);

        // A host keeps its hyphens: they are not keys of the configuration to normalize.
        self::assertSame(['site-proof', [self::TOKEN], ['example.org' => [self::OTHER_TOKEN], 'xn--caf-dma.example' => [self::TOKEN]]], $document->getArguments());
        self::assertSame([['path' => 'site-proof.txt']], $document->getTag('phil_well_known.document'));
    }

    public function testTheProofFileOfAnotherName(): void
    {
        $document = $this->load([['well_known' => ['name' => 'their-proof']]])->getDefinition(ProofFileDocument::class);

        self::assertSame(['their-proof', [], []], $document->getArguments());
        self::assertSame([['path' => 'their-proof.txt']], $document->getTag('phil_well_known.document'));
    }

    public function testTheOrganizationsNamedByTheApplication(): void
    {
        $container = $this->load([['organizations' => ['names' => 'app.names']]], self::TWIG + self::ORGANIZATIONS);

        self::assertFalse($container->hasDefinition(OrganizationsBundleNames::class));
        self::assertEquals(new Reference('app.names'), $container->getDefinition(VerificationMarksExtension::class)->getArgument(1));
    }

    public function testTheOrganizationsOfTheOrganizationsBundle(): void
    {
        $container = $this->load([['organizations' => ['type' => 'org']]], self::TWIG + self::ORGANIZATIONS);

        self::assertEquals([new Reference(OrganizationStore::class), 'org'], $container->getDefinition(OrganizationsBundleNames::class)->getArguments());
        self::assertSame(OrganizationsBundleNames::class, (string) $container->getAlias(OrganizationNamesInterface::class));
        self::assertEquals(new Reference(OrganizationsBundleNames::class), $container->getDefinition(VerificationMarksExtension::class)->getArgument(1));
        self::assertSame('organization', $this->load([], self::ORGANIZATIONS)->getDefinition(OrganizationsBundleNames::class)->getArgument(1));
    }

    public function testTheOrganizationsBundleRegisteredByItsExtension(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'phil_organizations';
            }
        });
        $this->extension()->load([], $container);

        self::assertTrue($container->hasDefinition(OrganizationsBundleNames::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'a token in capitals' => [['well_known' => ['tokens' => [strtoupper(self::TOKEN)]]], 'A token is 32 lowercase hexadecimal characters'];
        yield 'a token too short' => [['well_known' => ['tokens' => ['0123']]], 'A token is 32 lowercase hexadecimal characters'];
        yield 'a token that is not text' => [['well_known' => ['tokens' => [12]]], 'A token is 32 lowercase hexadecimal characters'];
        yield 'a token of a host in capitals' => [['well_known' => ['hosts' => ['example.org' => [strtoupper(self::TOKEN)]]]], 'A token is 32 lowercase hexadecimal characters'];
        yield 'a host in capitals' => [['well_known' => ['hosts' => ['Example.org' => [self::TOKEN]]]], 'A host is a domain name in its lowercase ASCII form'];
        yield 'a host in Unicode' => [['well_known' => ['hosts' => ['café.example' => [self::TOKEN]]]], 'A host is a domain name'];
        yield 'a host with a port' => [['well_known' => ['hosts' => ['example.org:8080' => [self::TOKEN]]]], 'A host is a domain name'];
        yield 'a proof file name in capitals' => [['well_known' => ['name' => 'Proof']], 'The name of a domain proof'];
        yield 'a proof file name that is not text' => [['well_known' => ['name' => 7]], 'The name of a domain proof'];
        yield 'an organization type in capitals' => [['organizations' => ['type' => 'Org']], 'The type of a subject is 1 to 32 lowercase letters'];
        yield 'an unknown store' => [['store' => 'redis'], 'redis'];
        yield 'a subject type in capitals' => [['subject_type' => 'Member'], 'The type of a subject is 1 to 32 lowercase letters'];
        yield 'a subject type that is not text' => [['subject_type' => 7], 'The type of a subject'];
        yield 'a verifier by email' => [['verifiers' => ['ada@example.com']], 'A verifier is a member identifier'];
        yield 'a verifier that is not text' => [['verifiers' => [12]], 'A verifier is a member identifier'];
        yield 'an organization without its type' => [['spokespeople' => ['o1' => ['member-1']]], 'An organization is named by its key'];
        yield 'a spokesperson by email' => [['spokespeople' => ['organization:o1' => ['ada@example.com']]], 'A spokesperson is a member identifier'];
        yield 'a spokesperson that is not text' => [['spokespeople' => ['organization:o1' => [12]]], 'A spokesperson is a member identifier'];
        yield 'a proof name in capitals' => [['proof_name' => 'Proof'], 'The name of a domain proof'];
        yield 'a proof name that is not text' => [['proof_name' => 7], 'The name of a domain proof'];
        yield 'a timeout too long' => [['http' => ['timeout' => 61]], 'The limits of the reads'];
        yield 'too few bytes' => [['http' => ['max_bytes' => 10]], 'The limits of the reads'];
        yield 'too many redirects' => [['http' => ['max_redirects' => 11]], 'The limits of the reads'];
        yield 'a User-Agent on two lines' => [['http' => ['user_agent' => "a\nb"]], 'The limits of the reads'];
        yield 'a period too short' => [['recheck' => ['after' => 'PT59M']], 'The period of the rechecks is an ISO 8601 duration from "PT1H" to "P366D"'];
        yield 'a period too long' => [['recheck' => ['after' => 'P367D']], 'The period of the rechecks'];
        yield 'a period that is no duration' => [['recheck' => ['after' => 'a month']], 'The period of the rechecks'];
        yield 'a period that is not text' => [['recheck' => ['after' => 30]], 'The period of the rechecks'];
        yield 'a grace too long' => [['recheck' => ['grace' => 'P91D']], 'The grace of an unreadable proof'];
        yield 'a batch of none' => [['recheck' => ['batch' => 0]], 'batch'];
        yield 'a batch too large' => [['recheck' => ['batch' => 1001]], 'batch'];
        yield 'a schedule that is no time' => [['recheck' => ['schedule' => ['every' => 'sometimes']]], 'The period is a positive relative time'];
        yield 'a schedule that goes back' => [['recheck' => ['schedule' => ['every' => '-1 hour']]], 'The period is a positive relative time'];
        yield 'a schedule of nothing' => [['recheck' => ['schedule' => ['every' => '0 hours']]], 'The period is a positive relative time'];
        yield 'a schedule that is not text' => [['recheck' => ['schedule' => ['every' => 3600]]], 'The period is a positive relative time'];
        yield 'an hour past the day' => [['recheck' => ['schedule' => ['time' => '24:00']]], 'The time is HH:MM, in UTC'];
        yield 'a time with more after it' => [['recheck' => ['schedule' => ['time' => "04:00\n"]]], 'The time is HH:MM, in UTC'];
        yield 'a time that is not text' => [['recheck' => ['schedule' => ['time' => 400]]], 'The time is HH:MM, in UTC'];
        yield 'an empty connection' => [['connection' => ''], 'connection'];
        yield 'an empty layout' => [['layout' => ''], 'layout'];
        yield 'an empty route parameter' => [['profile' => ['parameter' => '']], 'parameter'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAWrongValueStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilVerificationMarksBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
