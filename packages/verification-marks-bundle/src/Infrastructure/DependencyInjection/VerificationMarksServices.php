<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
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
use Phil\WellKnownBundle\Application\Contract\WellKnownDocument;
use Phil\WellKnownBundle\Infrastructure\DependencyInjection\WellKnownServices;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The bundle's services: the store, the policy and the `VerificationMarks` service, the proofs read through
 * phil/safe-http and the resolver, then each integration — the schema listener, the rechecks by message, schedule and
 * command, the privacy requests, the proof file of phil/well-known-bundle, the names of phil/organizations-bundle, the
 * Twig functions, the pages — only when what it needs is there.
 *
 * @phpstan-type Config array{
 *     store: string,
 *     connection: string,
 *     subject_type: string,
 *     policy: ?string,
 *     verifiers: list<string>,
 *     spokespeople: array<string, list<string>>,
 *     proof_name: string,
 *     profile: array{service: ?string, route: ?string, parameter: string},
 *     http: array{timeout: float, max_duration: float, max_bytes: int, max_redirects: int, user_agent: string},
 *     dns: array{resolver: ?string},
 *     members: ?string,
 *     pages: bool,
 *     layout: string,
 *     recheck: array{after: string, grace: string, batch: int, schedule: array{enabled: bool, every: string, time: string}},
 *     organizations: array{names: ?string, type: string},
 *     well_known: array{enabled: bool, name: ?string, tokens: list<string>, hosts: array<string, list<string>>},
 *     privacy: array{enabled: bool},
 * }
 */
final class VerificationMarksServices
{
    public const string HTTP_CLIENT = 'phil_verification_marks.http_client';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::store($container, $config['store'], $config['connection']);

        if (null === $config['policy']) {
            $container->register(NamedVerifiers::class, NamedVerifiers::class)->setArguments([$config['verifiers'], $config['spokespeople']]);
        }

        $container->setAlias(VerifierPolicyInterface::class, $config['policy'] ?? NamedVerifiers::class)->setPublic(true);
        $container->register(VerificationMarks::class, VerificationMarks::class)
            ->setArguments([
                new Reference(VerificationMarksStoreInterface::class),
                new Reference('clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Reference(VerifierPolicyInterface::class),
                $config['proof_name'],
            ])
            ->setPublic(true);

        self::proofs($container, $config);
        self::profiles($container, $config['profile']);
        self::recheck($container, $config['recheck']['schedule']);

        if ($config['privacy']['enabled'] && interface_exists(PersonalDataEraser::class)) {
            $container->register(VerificationMarksPrivacy::class, VerificationMarksPrivacy::class)
                ->setArguments([new Reference(VerificationMarks::class), $config['subject_type']])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }

        self::wellKnown($container, $config['well_known'], $config['proof_name']);
        $names = self::organizationNames($container, $config['organizations']);

        if (self::has($container, 'twig', 'TwigBundle')) {
            $container->register(VerificationMarksExtension::class, VerificationMarksExtension::class)
                ->setArguments([new Reference(VerificationMarks::class), null === $names ? null : new Reference($names)])
                ->addTag('twig.attribute_extension')
                // Its functions are methods of the service: Twig calls them on the runtime the tag registers.
                ->addTag('twig.runtime');

            if ($config['pages']) {
                self::pages($container, $config);
            }
        }
    }

    private static function store(ContainerBuilder $container, string $store, string $connection): void
    {
        if ('memory' === $store) {
            $container->register(InMemoryVerificationMarksStore::class, InMemoryVerificationMarksStore::class);
            $container->setAlias(VerificationMarksStoreInterface::class, InMemoryVerificationMarksStore::class)->setPublic(true);

            return;
        }

        $dbal = new Reference('doctrine.dbal.'.$connection.'_connection');
        $container->register(DbalVerificationMarksStore::class, DbalVerificationMarksStore::class)->setArguments([$dbal]);
        $container->setAlias(VerificationMarksStoreInterface::class, DbalVerificationMarksStore::class)->setPublic(true);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $container->register(VerificationMarksSchemaListener::class, VerificationMarksSchemaListener::class)
                ->setArguments([$dbal])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * @param Config $config
     */
    private static function proofs(ContainerBuilder $container, array $config): void
    {
        $http = $config['http'];
        $container->register(self::HTTP_CLIENT, SafeHttpClient::class)
            ->setArguments([
                new Reference('http_client', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Definition(Limits::class, [$http['timeout'], $http['max_duration'], $http['max_bytes'], $http['max_redirects'], $http['user_agent']]),
            ])
            ->addTag('kernel.reset', ['method' => 'reset']);
        $container->register(SafeProofReader::class, SafeProofReader::class)->setArguments([new Reference(self::HTTP_CLIENT)]);

        if (null === $config['dns']['resolver']) {
            $container->register(DnsGetRecordTxt::class, DnsGetRecordTxt::class);
        }

        $container->setAlias(TxtRecordsInterface::class, $config['dns']['resolver'] ?? DnsGetRecordTxt::class);
        $container->register(ProofChecks::class, ProofChecks::class)
            ->setArguments([
                new Reference(VerificationMarks::class),
                new Reference(VerificationMarksStoreInterface::class),
                new Reference(SafeProofReader::class),
                new Reference(TxtRecordsInterface::class),
                new Reference('clock'),
                $config['recheck']['after'],
                $config['recheck']['grace'],
                $config['recheck']['batch'],
            ])
            ->setPublic(true);
    }

    /**
     * @param array{service: ?string, route: ?string, parameter: string} $profile
     */
    private static function profiles(ContainerBuilder $container, array $profile): void
    {
        if (null !== $profile['service']) {
            $container->setAlias(ProfileAddressesInterface::class, $profile['service']);

            return;
        }

        if (null !== $profile['route']) {
            $container->register(RouteProfileAddresses::class, RouteProfileAddresses::class)->setArguments([new Reference('router'), $profile['route'], $profile['parameter']]);
            $container->setAlias(ProfileAddressesInterface::class, RouteProfileAddresses::class);
        }
    }

    /**
     * @param array{enabled: bool, every: string, time: string} $schedule
     */
    private static function recheck(ContainerBuilder $container, array $schedule): void
    {
        $checks = new Reference(ProofChecks::class);

        if (interface_exists(MessageBusInterface::class)) {
            $container->register(RecheckMarksHandler::class, RecheckMarksHandler::class)
                ->setArguments([$checks])
                ->addTag('messenger.message_handler', ['handles' => RecheckMarks::class]);
        }

        if ($schedule['enabled'] && interface_exists(ScheduleProviderInterface::class)) {
            $container->register(VerificationMarksSchedule::class, VerificationMarksSchedule::class)
                ->setArguments([$schedule['every'], $schedule['time']])
                ->addTag('scheduler.schedule_provider', ['name' => VerificationMarksSchedule::NAME]);
        }

        if (class_exists(Command::class)) {
            $container->register(RecheckCommand::class, RecheckCommand::class)
                ->setArguments([$checks])
                ->addTag('console.command', ['command' => RecheckCommand::NAME, 'description' => 'Checks again the links and domains of the verification marks']);
        }
    }

    /**
     * @param array{enabled: bool, name: ?string, tokens: list<string>, hosts: array<string, list<string>>} $wellKnown
     */
    private static function wellKnown(ContainerBuilder $container, array $wellKnown, string $proofName): void
    {
        if (!$wellKnown['enabled']) {
            return;
        }

        if (!interface_exists(WellKnownDocument::class)) {
            throw new LogicException('phil/verification-marks-bundle serves the file of "phil_verification_marks.well_known" through phil/well-known-bundle: install it and register PhilWellKnownBundle, or set "phil_verification_marks.well_known" to false.');
        }

        $name = $wellKnown['name'] ?? $proofName;
        $container->register(ProofFileDocument::class, ProofFileDocument::class)
            ->setArguments([$name, $wellKnown['tokens'], $wellKnown['hosts']])
            ->addTag(WellKnownServices::DOCUMENT_TAG, ['path' => $name.'.txt']);
    }

    /**
     * The service that names the organizations: the application's, else the one on phil/organizations-bundle when it is
     * registered, else none.
     *
     * @param array{names: ?string, type: string} $organizations
     */
    private static function organizationNames(ContainerBuilder $container, array $organizations): ?string
    {
        if (null !== $organizations['names']) {
            return $organizations['names'];
        }

        if (!interface_exists(OrganizationStore::class) || !self::has($container, 'phil_organizations', 'PhilOrganizationsBundle')) {
            return null;
        }

        $container->register(OrganizationsBundleNames::class, OrganizationsBundleNames::class)->setArguments([new Reference(OrganizationStore::class), $organizations['type']]);
        $container->setAlias(OrganizationNamesInterface::class, OrganizationsBundleNames::class);

        return OrganizationsBundleNames::class;
    }

    /**
     * @param Config $config
     */
    private static function pages(ContainerBuilder $container, array $config): void
    {
        if (null === $config['members']) {
            $container->register(TokenMemberDirectory::class, TokenMemberDirectory::class)->setArguments([new Reference(RequirementsPass::TOKEN_STORAGE)]);
        }

        $container->setAlias(MemberDirectoryInterface::class, $config['members'] ?? TokenMemberDirectory::class);
        $container->register(MarksGuard::class, MarksGuard::class)->setArguments([new Reference(RequirementsPass::TOKEN_MANAGER)]);
        $container->register(Access::class, Access::class)->setArguments([new Reference(MemberDirectoryInterface::class), $config['subject_type']]);
        $container->register(Pages::class, Pages::class)->setArguments([new Reference('twig'), $config['layout']]);

        $marks = new Reference(VerificationMarks::class);
        $shared = [new Reference(Access::class), new Reference(MarksGuard::class), new Reference(Pages::class), new Reference('router')];
        $container->register(MarksController::class, MarksController::class)
            ->setArguments([$marks, new Reference(ProofChecks::class), new Reference(ProfileAddressesInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), ...$shared])
            ->setPublic(true);
        $container->register(VerifierController::class, VerifierController::class)->setArguments([$marks, ...$shared, new Reference(RequirementsPass::AUTHORIZATION_CHECKER)])->setPublic(true);
    }

    /**
     * Whether the application has a bundle: its extension, in a container that has them all, else its name among the
     * kernel's bundles, which is all an extension sees of the others while it loads.
     */
    private static function has(ContainerBuilder $container, string $extension, string $bundle): bool
    {
        if ($container->hasExtension($extension)) {
            return true;
        }

        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
