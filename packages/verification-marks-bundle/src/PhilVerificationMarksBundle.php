<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle;

use DateInterval;
use DateTimeImmutable;
use Override;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\VerificationMarks\DomainName;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\VerificationMarksExceptionInterface;
use Phil\VerificationMarks\Identifier;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\VerificationMarksServices;
use Phil\VerificationMarksBundle\Infrastructure\Http\Pages;
use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Throwable;

/**
 * The marks of phil/verification-marks in a Symfony application: the `VerificationMarks` service on its policy, its
 * marks and domain challenges in two Doctrine DBAL tables that keep one standing mark per claim, the sites and the
 * domain files read through phil/safe-http and the TXT records through the system's resolver, the pages that prove,
 * grant and revoke, the rechecks by message, command and schedule, the Twig functions that show the marks beside a name,
 * and the export and the erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_verification_marks:
 *     verifiers: ['member-1']
 *     profile:
 *         route: app_member_profile
 *     recheck:
 *         schedule: true
 * ```
 */
final class PhilVerificationMarksBundle extends AbstractBundle
{
    private const string TIME = '/^([01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_verification_marks';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $notMember = static fn (mixed $member): bool => !self::isValid(static fn (): string => Identifier::member(\is_string($member) ? $member : ''));
        $notToken = static fn (mixed $token): bool => !self::isValid(static fn (): DomainProof => new DomainProof(DomainProof::DEFAULT_NAME, 'example.org', \is_string($token) ? $token : ''));
        $notType = static fn (mixed $type): bool => !self::isValid(static fn (): SubjectRef => new SubjectRef(\is_string($type) ? $type : '', 'x'));

        $definition->rootNode()
            ->children()
                ->enumNode('store')
                    ->info('Where the marks are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')->info('The Doctrine DBAL connection of the tables.')->cannotBeEmpty()->defaultValue('default')->end()
                ->scalarNode('subject_type')
                    ->info("The type of the subject the pages and the privacy requests give a member's marks to.")
                    ->defaultValue('member')
                    ->validate()->ifTrue($notType)->thenInvalid('The type of a subject is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter; %s is not.')->end()
                ->end()
                ->scalarNode('policy')
                    ->info('The service that says who may grant marks and speak for an organization, a VerifierPolicyInterface; the verifiers and spokespeople below when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('verifiers')
                    ->info('The members who grant marks, by their identifier; nobody when empty.')
                    ->scalarPrototype()
                        ->validate()->ifTrue($notMember)->thenInvalid('A verifier is a member identifier of 1 to 191 bytes of printable UTF-8, never an email address; %s is not.')->end()
                    ->end()
                ->end()
                ->arrayNode('spokespeople')
                    ->info('The members who speak for each organization, by the key of the organization, "type:id".')
                    ->useAttributeAsKey('organization')
                    ->normalizeKeys(false)
                    ->validate()->ifTrue(static fn (array $organizations): bool => array_any(array_keys($organizations), static fn (int|string $key): bool => !self::isValid(static fn (): SubjectRef => SubjectRef::fromKey((string) $key))))->thenInvalid('An organization is named by its key, a type and an identifier joined by ":"; %s holds one that is not.')->end()
                    ->arrayPrototype()
                        ->scalarPrototype()
                            ->validate()->ifTrue($notMember)->thenInvalid('A spokesperson is a member identifier of 1 to 191 bytes of printable UTF-8, never an email address; %s is not.')->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('proof_name')
                    ->info('The name of the TXT record and of the file a domain proof uses: _<name>.<domain> and /.well-known/<name>.txt.')
                    ->defaultValue(DomainProof::DEFAULT_NAME)
                    ->validate()->ifTrue(static fn (mixed $name): bool => !self::isValid(static fn (): string => DomainProof::name(\is_string($name) ? $name : '')))->thenInvalid('The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter; %s is not.')->end()
                ->end()
                ->arrayNode('profile')
                    ->info("Where a subject's profile is, the address a site links back to: no link is confirmed without it.")
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('service')->info('A service implementing ProfileAddressesInterface.')->defaultNull()->end()
                        ->scalarNode('route')->info("The route of the profile page, given the subject's identifier.")->defaultNull()->end()
                        ->scalarNode('parameter')->info("The route's parameter that takes the identifier.")->cannotBeEmpty()->defaultValue('id')->end()
                    ->end()
                ->end()
                ->arrayNode('http')
                    ->info("The limits of each read of a site or of a domain's file, through phil/safe-http.")
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->floatNode('timeout')->info('The seconds the host may stay silent.')->defaultValue(5.0)->end()
                        ->floatNode('max_duration')->info('The seconds the whole read may take, its redirects included.')->defaultValue(10.0)->end()
                        ->integerNode('max_bytes')->info('The bytes of a page kept; the library reads the first mebibyte of a page.')->defaultValue(1_048_576)->end()
                        ->integerNode('max_redirects')->info('The redirects followed.')->defaultValue(3)->end()
                        ->scalarNode('user_agent')->info('The User-Agent of the reads: a name for the site and a way to reach whoever runs it.')->cannotBeEmpty()->defaultValue('PhilVerificationMarks/0.1')->end()
                    ->end()
                    ->validate()->ifTrue(static fn (array $http): bool => !self::isLimits($http))->thenInvalid('The limits of the reads are those phil/safe-http takes: a timeout of 0.1 to 60 seconds, a duration of 0.1 to 120, 1 KiB to 64 MiB, 0 to 10 redirects, a User-Agent of printable ASCII; %s are not.')->end()
                ->end()
                ->arrayNode('dns')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('resolver')->info('A service implementing TxtRecordsInterface; null asks the system resolver through dns_get_record().')->defaultNull()->end()
                    ->end()
                ->end()
                ->scalarNode('members')
                    ->info('The service that names the member signed in and the member a verifier names, a MemberDirectoryInterface; the identifier of the Symfony user when null.')
                    ->defaultNull()
                ->end()
                ->booleanNode('pages')->info('Whether the bundle registers its pages, with Twig and Symfony Security.')->defaultTrue()->end()
                ->scalarNode('layout')->info('The template the pages extend, which defines the blocks title and content.')->cannotBeEmpty()->defaultValue(Pages::DEFAULT_LAYOUT)->end()
                ->arrayNode('recheck')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('after')
                            ->info('How long after its last check a link or a domain is checked again, an ISO 8601 duration from one hour to a year.')
                            ->defaultValue(ProofChecks::DEFAULT_AFTER)
                            ->validate()->ifTrue(static fn (mixed $after): bool => !self::isDuration($after, 'PT1H', 'P366D'))->thenInvalid('The period of the rechecks is an ISO 8601 duration from "PT1H" to "P366D"; %s is not.')->end()
                        ->end()
                        ->scalarNode('grace')
                            ->info('How long past that a proof that cannot be read is not yet taken as lost, an ISO 8601 duration of up to ninety days.')
                            ->defaultValue(ProofChecks::DEFAULT_GRACE)
                            ->validate()->ifTrue(static fn (mixed $grace): bool => !self::isDuration($grace, 'PT0S', 'P90D'))->thenInvalid('The grace of an unreadable proof is an ISO 8601 duration from "PT0S" to "P90D"; %s is not.')->end()
                        ->end()
                        ->integerNode('batch')->info('How many marks one round checks.')->min(1)->max(VerificationMarks::MAX_PAGE)->defaultValue(ProofChecks::DEFAULT_BATCH)->end()
                        ->arrayNode('schedule')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('every')
                                    ->info('The period a batch of links and domains is checked at, such as "1 hour" or "1 day".')
                                    ->defaultValue('1 hour')
                                    ->validate()->ifTrue(static fn (mixed $every): bool => !self::isPeriod($every))->thenInvalid('The period is a positive relative time, such as "1 hour" or "1 day"; %s is not.')->end()
                                ->end()
                                ->scalarNode('time')
                                    ->info('The UTC time of day, HH:MM, the first run starts at.')
                                    ->defaultValue('03:00')
                                    ->validate()->ifTrue(static fn (mixed $time): bool => !\is_string($time) || 1 !== preg_match(self::TIME, $time))->thenInvalid('The time is HH:MM, in UTC; %s is not.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('organizations')
                    ->info('The names of the organizations membership marks show, in place of their keys.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('names')
                            ->info('A service implementing OrganizationNamesInterface; null takes the organizations of phil/organizations-bundle when it is registered, else none.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('type')
                            ->info('The subject type of the organizations of phil/organizations-bundle.')
                            ->defaultValue('organization')
                            ->validate()->ifTrue($notType)->thenInvalid('The type of a subject is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter; %s is not.')->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('well_known')
                    ->info("The file /.well-known/<name>.txt that proves this site's own domain to another site of verification marks, served by phil/well-known-bundle.")
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('name')
                            ->info('The name of the proof the other site uses; proof_name when null.')
                            ->defaultNull()
                            ->validate()->ifTrue(static fn (mixed $name): bool => !self::isValid(static fn (): string => DomainProof::name(\is_string($name) ? $name : '')))->thenInvalid('The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter; %s is not.')->end()
                        ->end()
                        ->arrayNode('tokens')
                            ->info('The tokens the other sites gave, served on every host the hosts below do not name.')
                            ->scalarPrototype()
                                ->validate()->ifTrue($notToken)->thenInvalid('A token is 32 lowercase hexadecimal characters; %s is not.')->end()
                            ->end()
                        ->end()
                        ->arrayNode('hosts')
                            ->info('The tokens of each host this site answers for, keyed by the host in its lowercase ASCII form.')
                            ->useAttributeAsKey('host')
                            ->normalizeKeys(false)
                            ->validate()->ifTrue(static fn (array $hosts): bool => array_any(array_keys($hosts), static fn (int|string $host): bool => !self::isHost((string) $host)))->thenInvalid('A host is a domain name in its lowercase ASCII form, such as "xn--caf-dma.example"; %s holds one that is not.')->end()
                            ->arrayPrototype()
                                ->scalarPrototype()
                                    ->validate()->ifTrue($notToken)->thenInvalid('A token is 32 lowercase hexadecimal characters; %s is not.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->info('Answers the export and the erasure of phil/privacy-bundle, when installed.')
                    ->canBeDisabled()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{store: string, connection: string, subject_type: string, policy: ?string, verifiers: list<string>, spokespeople: array<string, list<string>>, proof_name: string, profile: array{service: ?string, route: ?string, parameter: string}, http: array{timeout: float, max_duration: float, max_bytes: int, max_redirects: int, user_agent: string}, dns: array{resolver: ?string}, members: ?string, pages: bool, layout: string, recheck: array{after: string, grace: string, batch: int, schedule: array{enabled: bool, every: string, time: string}}, organizations: array{names: ?string, type: string}, well_known: array{enabled: bool, name: ?string, tokens: list<string>, hosts: array<string, list<string>>}, privacy: array{enabled: bool}} $config */
        VerificationMarksServices::register($builder, $config);
    }

    /**
     * @param callable(): mixed $check a check of the library, which throws on a value it refuses
     */
    private static function isValid(callable $check): bool
    {
        try {
            $check();
        } catch (VerificationMarksExceptionInterface) {
            return false;
        }

        return true;
    }

    /**
     * Whether the host is a domain name in the form the request gives it: lowercase, in ASCII.
     */
    private static function isHost(string $host): bool
    {
        try {
            return DomainName::of($host) === $host;
        } catch (VerificationMarksExceptionInterface) {
            return false;
        }
    }

    /**
     * Whether phil/safe-http takes the limits: it alone says how far a read may go. The nodes typed the numbers, so
     * their fallbacks below only satisfy the analysis; a User-Agent may still be any scalar.
     *
     * @param array<array-key, mixed> $http
     */
    private static function isLimits(array $http): bool
    {
        try {
            new Limits(
                is_numeric($http['timeout']) ? (float) $http['timeout'] : 0.0,
                is_numeric($http['max_duration']) ? (float) $http['max_duration'] : 0.0,
                \is_int($http['max_bytes']) ? $http['max_bytes'] : 0,
                \is_int($http['max_redirects']) ? $http['max_redirects'] : -1,
                \is_string($http['user_agent']) ? $http['user_agent'] : '',
            );
        } catch (SafeHttpException) {
            return false;
        }

        return true;
    }

    /**
     * Whether the value is an ISO 8601 duration within the bounds, both included.
     */
    private static function isDuration(mixed $value, string $shortest, string $longest): bool
    {
        try {
            $interval = \is_string($value) ? new DateInterval($value) : null;
        } catch (Throwable) {
            return false;
        }

        if (!$interval instanceof DateInterval) {
            return false;
        }

        $origin = new DateTimeImmutable('@0');
        $end = $origin->add($interval);

        return $end >= $origin->add(new DateInterval($shortest)) && $end <= $origin->add(new DateInterval($longest));
    }

    private static function isPeriod(mixed $every): bool
    {
        try {
            $interval = \is_string($every) ? DateInterval::createFromDateString($every) : null;
        } catch (Throwable) {
            return false;
        }

        if (!$interval instanceof DateInterval) {
            return false;
        }

        $origin = new DateTimeImmutable('@0');

        return $origin->add($interval) > $origin;
    }
}
