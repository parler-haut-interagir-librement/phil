<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\DependencyInjection;

use DateMalformedStringException;
use DateTimeImmutable;
use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\PayloadReader;
use Phil\IdentityProviderBundle\Application\AccountAddresses;
use Phil\IdentityProviderBundle\Application\AccountErasure;
use Phil\IdentityProviderBundle\Application\AccountLinks;
use Phil\IdentityProviderBundle\Application\Accounts;
use Phil\IdentityProviderBundle\Application\Activity\RecentActivity;
use Phil\IdentityProviderBundle\Application\CodeAttempts;
use Phil\IdentityProviderBundle\Application\Contract\AccountIdGenerator;
use Phil\IdentityProviderBundle\Application\Contract\AccountMailer;
use Phil\IdentityProviderBundle\Application\Contract\AddressCanonicalizer;
use Phil\IdentityProviderBundle\Application\Contract\AfterResponse;
use Phil\IdentityProviderBundle\Application\Contract\AuditRecorder;
use Phil\IdentityProviderBundle\Application\Contract\ChallengeStore;
use Phil\IdentityProviderBundle\Application\Contract\ClaimsProvider;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;
use Phil\IdentityProviderBundle\Application\Contract\LinkOrigin;
use Phil\IdentityProviderBundle\Application\Contract\LogoutNotifier;
use Phil\IdentityProviderBundle\Application\Contract\SecretCipher;
use Phil\IdentityProviderBundle\Application\Contract\SigningKeySource;
use Phil\IdentityProviderBundle\Application\Contract\SmsSender;
use Phil\IdentityProviderBundle\Application\Contract\Transactions;
use Phil\IdentityProviderBundle\Application\EmailCanonicalizer;
use Phil\IdentityProviderBundle\Application\Event\IdentityEvent;
use Phil\IdentityProviderBundle\Application\ExternalIdentities;
use Phil\IdentityProviderBundle\Application\Identifier\UlidAccountIdGenerator;
use Phil\IdentityProviderBundle\Application\Identifier\UuidV7AccountIdGenerator;
use Phil\IdentityProviderBundle\Application\Journal;
use Phil\IdentityProviderBundle\Application\Modules;
use Phil\IdentityProviderBundle\Application\Oidc\Authorization;
use Phil\IdentityProviderBundle\Application\Oidc\ClientRegistry;
use Phil\IdentityProviderBundle\Application\Oidc\GrantRevocation;
use Phil\IdentityProviderBundle\Application\Oidc\LogoutTokens;
use Phil\IdentityProviderBundle\Application\Oidc\ProviderSettings;
use Phil\IdentityProviderBundle\Application\Oidc\SigningKeys;
use Phil\IdentityProviderBundle\Application\Oidc\Tokens;
use Phil\IdentityProviderBundle\Application\Oidc\UserClaims;
use Phil\IdentityProviderBundle\Application\Passkeys;
use Phil\IdentityProviderBundle\Application\PasswordRules;
use Phil\IdentityProviderBundle\Application\PhoneVerification;
use Phil\IdentityProviderBundle\Application\SecondFactors;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Application\SignedLinks;
use Phil\IdentityProviderBundle\Application\SignInMethods;
use Phil\IdentityProviderBundle\Domain\Contract\AccountAddressRepository;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Contract\AccountSessionRepository;
use Phil\IdentityProviderBundle\Domain\Contract\ClientRepository;
use Phil\IdentityProviderBundle\Domain\Contract\GrantRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkedIdentityRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkTokenRepository;
use Phil\IdentityProviderBundle\Domain\Contract\PasskeyRepository;
use Phil\IdentityProviderBundle\Domain\Contract\SecondFactorRepository;
use Phil\IdentityProviderBundle\Domain\Contract\SigningKeyRepository;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\IdentityProviderBundle\Domain\Oidc\ClientAuthMethod;
use Phil\IdentityProviderBundle\Domain\Oidc\SubjectType;
use Phil\IdentityProviderBundle\Domain\Security\LockoutPolicy;
use Phil\IdentityProviderBundle\Domain\Security\RecoveryCodes;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RelyingParty;
use Phil\IdentityProviderBundle\Infrastructure\Abuse\AbuseReports;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleActivityLog;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleRecorder;
use Phil\IdentityProviderBundle\Infrastructure\Audit\NullAuditRecorder;
use Phil\IdentityProviderBundle\Infrastructure\Console\CreateClientCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\DisableClientCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\ListClientsCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\PurgeCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\ReplaceClientKeysCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\RotateKeysCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\SealKeyCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\SealSigningKeysCommand;
use Phil\IdentityProviderBundle\Infrastructure\Console\SealTotpSecretsCommand;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineAccountAddressRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineAccountRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineLinkedIdentityRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineLinkTokenRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrinePasskeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineSecondFactorRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineSigningKeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Doctrine\DoctrineTransactions;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalProviders;
use Phil\IdentityProviderBundle\Infrastructure\Federation\LinkIntents;
use Phil\IdentityProviderBundle\Infrastructure\Http\AccountController;
use Phil\IdentityProviderBundle\Infrastructure\Http\ActivityController;
use Phil\IdentityProviderBundle\Infrastructure\Http\AuthenticatorRouteController;
use Phil\IdentityProviderBundle\Infrastructure\Http\ExternalController;
use Phil\IdentityProviderBundle\Infrastructure\Http\LoginLinkController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\AuthorizeController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\EndSessionController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\MetadataController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\TokenController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Oidc\UserinfoController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Pages;
use Phil\IdentityProviderBundle\Infrastructure\Http\PasskeyController;
use Phil\IdentityProviderBundle\Infrastructure\Http\PhoneController;
use Phil\IdentityProviderBundle\Infrastructure\Http\SessionController;
use Phil\IdentityProviderBundle\Infrastructure\Http\StepUpController;
use Phil\IdentityProviderBundle\Infrastructure\Http\TerminateAfterResponse;
use Phil\IdentityProviderBundle\Infrastructure\Http\TotpController;
use Phil\IdentityProviderBundle\Infrastructure\Mailer\AfterResponseAccountMailer;
use Phil\IdentityProviderBundle\Infrastructure\Mailer\MailerAccountMailer;
use Phil\IdentityProviderBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountAddressRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkedIdentityRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkTokenRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryPasskeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySecondFactorRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySigningKeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Messenger\MessengerLogoutNotifier;
use Phil\IdentityProviderBundle\Infrastructure\Messenger\SendLogoutToken;
use Phil\IdentityProviderBundle\Infrastructure\Messenger\SendLogoutTokenHandler;
use Phil\IdentityProviderBundle\Infrastructure\Notifier\NotifierSmsSender;
use Phil\IdentityProviderBundle\Infrastructure\Privacy\IdentityPrivacy;
use Phil\IdentityProviderBundle\Infrastructure\Routing\RouteLoader;
use Phil\IdentityProviderBundle\Infrastructure\Routing\RouterLinkOrigin;
use Phil\IdentityProviderBundle\Infrastructure\Secret\RecoveryCodesFactory;
use Phil\IdentityProviderBundle\Infrastructure\Security\AccountUserChecker;
use Phil\IdentityProviderBundle\Infrastructure\Security\AccountUserProvider;
use Phil\IdentityProviderBundle\Infrastructure\Security\ExternalAuthenticator;
use Phil\IdentityProviderBundle\Infrastructure\Security\LoginLinkIntentListener;
use Phil\IdentityProviderBundle\Infrastructure\Security\LoginRateLimiter;
use Phil\IdentityProviderBundle\Infrastructure\Security\OneTimeCodeAuthenticator;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasskeyAuthenticator;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasswordCheckSemaphore;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasswordSignInListener;
use Phil\IdentityProviderBundle\Infrastructure\Security\ReAuthenticationEntryPoint;
use Phil\IdentityProviderBundle\Infrastructure\Security\RegistrationRateLimiter;
use Phil\IdentityProviderBundle\Infrastructure\Security\SecondFactorListener;
use Phil\IdentityProviderBundle\Infrastructure\Security\SemaphorePasswordHasherFactory;
use Phil\IdentityProviderBundle\Infrastructure\Security\SessionChallengeStore;
use Phil\IdentityProviderBundle\Infrastructure\Security\SessionListener;
use Phil\IdentityProviderBundle\Infrastructure\Security\StepUpVoter;
use Phil\IdentityProviderBundle\Infrastructure\Twig\IdentityExtension;
use Phil\IdentityProviderBundle\Infrastructure\Twig\KitComponents;
use Phil\Passwords\Breach\Adapter\PwnedPasswordsSource;
use Phil\Passwords\Breach\BreachChecker;
use Phil\Passwords\Strength\Score;
use Phil\Passwords\Strength\StrengthEstimator;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\RateLimit\RateLimitGuard;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\KeyManagement\EncrypterInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Notifier\Texter;
use Symfony\Component\Notifier\TexterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;
use Symfony\Component\Security\Http\LoginLink\LoginLinkHandlerInterface;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The services of the configuration, module by module: a module off registers nothing of its own.
 *
 * @phpstan-type Config array{
 *     secret: string,
 *     previous_secrets: list<string>,
 *     site_name: string,
 *     modules: array<string, bool>,
 *     store: string,
 *     entity_manager: string,
 *     clock: string,
 *     layout: string,
 *     kit_subdirectory: ?string,
 *     accounts: array{id_generator: string, strip_subaddress: bool, canonicalizer: ?string},
 *     registration: array{enabled: bool, rate_limit: array{enabled: bool, per_ip: array{limit: positive-int, interval: string}, per_address: array{limit: positive-int, interval: string}, resend_delay: string}},
 *     public_origin: ?string,
 *     require_verified_email: bool,
 *     login_route: ?string,
 *     default_target: string,
 *     open_routes: list<string>,
 *     mailer: array{from: ?string},
 *     password: array{min_score: int<0, 4>, breach_check: bool, strength_meter: bool, http_client: string, semaphore: array{enabled: bool, slots: positive-int, wait: float, lock_factory: ?string}},
 *     lockout: array{enabled: bool, threshold: positive-int, base: positive-int, max: positive-int},
 *     login_limiter: array{enabled: bool, max_attempts: positive-int, network_max_attempts: positive-int, account_max_attempts: positive-int, interval: string, cache_pool: string, lock_factory: ?string, single_server: bool},
 *     links: array{verify_lifetime: positive-int, reset_lifetime: positive-int, mode: string},
 *     passkeys: array{rp_id: ?string, rp_name: ?string, origins: list<string>, require_user_verification: bool, attestation: array{conveyance: string, trusted_roots: list<string>, require_trusted: bool, allowed_aaguids: list<string>, denied_aaguids: list<string>, backup: string}},
 *     totp: array{issuer: ?string, window: int<0, 10>, lockout: array{threshold: positive-int, base: positive-int, max: positive-int}},
 *     sms: array{sender: ?string, from: string, message: string, lifetime: positive-int, attempts: positive-int},
 *     step_up: array{attribute: string, lifetime: positive-int},
 *     sessions: array{touch_interval: non-negative-int, idle_timeout: non-negative-int, max_age: non-negative-int},
 *     external: array{link_verified_email: bool, register: bool},
 *     oidc: array{issuer: ?string, algorithm: string, code_lifetime: positive-int, access_token_lifetime: positive-int, id_token_lifetime: positive-int, refresh_token_lifetime: positive-int, key_activation_delay: non-negative-int, retired_key_retention: non-negative-int, allow_localhost: bool, lock_factory: string, signing_keys: array{source: string, automatic_rotation: bool, files: list<array{path: string, kid: ?string}>, sealed: bool, service: ?string}, extra_scopes: list<string>, client_authentication: array{methods: non-empty-list<string>, clock_skew: int<0, 300>, assertion_max_lifetime: int<1, 3600>, legacy_assertion_audiences: bool}, require_nonce_without_pkce: bool, actor_chain_limit: int<1, 5>, token_exchange: bool, refresh_token_bound_to_session: bool, session_max_age: ?positive-int, id_token: array{acr: ?string, idp: ?string, session_start: bool}, subject: array{type: string, salt: ?string}, backchannel_logout: array{enabled: bool, bus: string, http_client: string, timeout: positive-int}},
 *     secrets: array{kms_key: ?string, encrypter: string, decrypter: string},
 *     audit: string,
 *     activity: array{log: string, days: positive-int, limit: positive-int},
 * }
 */
final class IdentityProviderServices
{
    public const string STORE_DOCTRINE = 'doctrine';

    public const string STORE_MEMORY = 'memory';

    /** The account identifiers of `accounts.id_generator`. */
    public const string ID_ULID = 'ulid';

    public const string ID_UUID_V7 = 'uuid_v7';

    /** The modes of `links.mode`. */
    public const string LINKS_SIGNED = 'signed';

    public const string LINKS_STORED = 'stored';

    /** The stored mode of the links, which maps the model of the link tokens as a module maps its own. */
    public const string STORED_LINKS = 'stored_links';

    /** The sources of `oidc.signing_keys.source`. */
    public const string KEYS_DATABASE = 'database';

    public const string KEYS_FILE = 'file';

    public const string KEYS_SERVICE = 'service';

    public const string USER_PROVIDER = 'phil_identity_provider.user_provider';

    /** The limiter that the firewall's `login_throttling` names with its option `limiter`. */
    public const string LOGIN_LIMITER = 'phil_identity_provider.login_limiter';

    public const string USER_CHECKER = 'phil_identity_provider.user_checker';

    /** The parameter of `public_origin`, read when the kernel boots. */
    public const string PUBLIC_ORIGIN = 'phil_identity_provider.public_origin';

    /** The limits of registration, `registration.rate_limit`. */
    public const string REGISTRATION_LIMITER = 'phil_identity_provider.registration_limiter';

    public const string RE_AUTHENTICATION_ENTRY_POINT = 'phil_identity_provider.re_authentication_entry_point';

    /** The tag of the services that add claims to userinfo. */
    public const string CLAIMS_PROVIDER_TAG = 'phil_identity_provider.claims_provider';

    /** The transports of the Mailer component, which the account emails go through without the bus. */
    public const string MAILER_TRANSPORTS = 'mailer.transports';

    /** The renderer of the Twig templates of an email, run before the email leaves. */
    public const string BODY_RENDERER = 'twig.mime_body_renderer';

    /** The SMS transports of the Notifier component, which the codes go through without the bus. */
    public const string TEXTER_TRANSPORTS = 'texter.transports';

    /** The tags phil/privacy-bundle collects its exporters and erasers by. */
    public const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    public const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    /** The stores of each module, with their Doctrine and memory implementations. */
    private const array REPOSITORIES = [
        Modules::ACCOUNTS => [
            AccountRepository::class => [DoctrineAccountRepository::class, InMemoryAccountRepository::class],
            AccountAddressRepository::class => [DoctrineAccountAddressRepository::class, InMemoryAccountAddressRepository::class],
        ],
        self::STORED_LINKS => [LinkTokenRepository::class => [DoctrineLinkTokenRepository::class, InMemoryLinkTokenRepository::class]],
        Modules::PASSKEYS => [PasskeyRepository::class => [DoctrinePasskeyRepository::class, InMemoryPasskeyRepository::class]],
        Modules::TOTP => [SecondFactorRepository::class => [DoctrineSecondFactorRepository::class, InMemorySecondFactorRepository::class]],
        Modules::SESSIONS => [AccountSessionRepository::class => [DoctrineAccountSessionRepository::class, InMemoryAccountSessionRepository::class]],
        Modules::EXTERNAL => [LinkedIdentityRepository::class => [DoctrineLinkedIdentityRepository::class, InMemoryLinkedIdentityRepository::class]],
        Modules::OIDC => [
            ClientRepository::class => [DoctrineClientRepository::class, InMemoryClientRepository::class],
            GrantRepository::class => [DoctrineGrantRepository::class, InMemoryGrantRepository::class],
            SigningKeyRepository::class => [DoctrineSigningKeyRepository::class, InMemorySigningKeyRepository::class],
        ],
    ];

    /** The directory of the models of each module, under `src/Domain/Model`, which Doctrine maps when it is on. */
    public const array MODEL_DIRECTORIES = [
        Modules::ACCOUNTS => 'Account',
        Modules::PASSKEYS => 'Passkey',
        Modules::TOTP => 'Totp',
        Modules::SESSIONS => 'Session',
        Modules::EXTERNAL => 'External',
        Modules::OIDC => 'Oidc',
        self::STORED_LINKS => 'Link',
    ];

    private const string AUDIT_BUNDLE = 'PhilAuditBundle';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $modules = array_keys(array_filter($config['modules']));
        self::assertModules($modules, $config);
        KeyAndAttestationServices::assertSecrets($modules, $config['secrets'], interface_exists(EncrypterInterface::class), $config['oidc']['signing_keys']['source']);
        $clock = new Reference($config['clock']);

        $activity = self::activityLog($container, $config);

        if (null !== $activity) {
            $modules[] = Modules::ACTIVITY;
        }

        $container->register(Modules::class, Modules::class)->setArguments([$modules]);
        self::stores($container, $config, self::LINKS_STORED === $config['links']['mode'] ? [...$modules, self::STORED_LINKS] : $modules);
        self::common($container, $config, $clock);
        self::security($container, $config, $modules, $clock);
        self::methods($container, $config, $modules, $clock);

        if (\in_array(Modules::OIDC, $modules, true)) {
            self::oidc($container, $config, $clock);
        }

        self::erasure($container, $clock);

        if (null !== $activity) {
            $container->register(RecentActivity::class, RecentActivity::class)
                ->setArguments([new Reference($activity), $clock, $config['activity']['days'], $config['activity']['limit']])
                ->setPublic(true);
        }

        self::pages($container, $config, $modules);
    }

    /**
     * The log the recent activity page reads, `null` when there is none: with "auto", phil/audit-bundle's when the
     * events are written there — "audit" on "auto" and that bundle registered —, since a recorder of the application
     * writes where the bundle cannot know. `AuditTrailPass` takes the page back when that bundle has no trail.
     *
     * @param Config $config
     */
    private static function activityLog(ContainerBuilder $container, array $config): ?string
    {
        $log = $config['activity']['log'];

        if ('none' === $log) {
            return null;
        }

        if ('auto' !== $log) {
            return $log;
        }

        if ('auto' !== $config['audit'] || !self::hasAuditBundle($container)) {
            return null;
        }

        $container->register(AuditBundleActivityLog::class, AuditBundleActivityLog::class)
            ->setArguments([new Reference(AuditLog::class), new Reference(PayloadReader::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]);

        return AuditBundleActivityLog::class;
    }

    /**
     * Read from `kernel.bundles`: an extension loads in a container of its own, without the services of the others.
     */
    private static function hasAuditBundle(ContainerBuilder $container): bool
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && \array_key_exists(self::AUDIT_BUNDLE, $bundles);
    }

    /**
     * The export and the erasure of an account's data, given to phil/privacy-bundle when it is installed: each store
     * of a module turned off is left out.
     */
    private static function erasure(ContainerBuilder $container, Reference $clock): void
    {
        $optional = static fn (string $id): Reference => new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->register(AccountErasure::class, AccountErasure::class)
            ->setArguments([
                new Reference(AccountRepository::class),
                new Reference(AccountAddressRepository::class),
                new Reference(Journal::class),
                $clock,
                $optional(Sessions::class),
                $optional(AccountSessionRepository::class),
                $optional(GrantRepository::class),
                $optional(ClientRepository::class),
                $optional(PasskeyRepository::class),
                $optional(SecondFactorRepository::class),
                $optional(LinkedIdentityRepository::class),
                new Reference(SignedLinks::class),
            ])
            ->setPublic(true);

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(IdentityPrivacy::class, IdentityPrivacy::class)
                ->setArguments([new Reference(AccountErasure::class)])
                ->addTag(self::PRIVACY_EXPORTER_TAG)
                ->addTag(self::PRIVACY_ERASER_TAG);
        }
    }

    /**
     * @param list<string> $modules
     * @param Config       $config
     */
    private static function assertModules(array $modules, array $config): void
    {
        if (!\in_array(Modules::ACCOUNTS, $modules, true)) {
            throw new InvalidConfigurationException('The module "accounts" holds the accounts every other module works on: it cannot be turned off.');
        }

        if (\in_array(Modules::PASSKEYS, $modules, true) && (null === $config['passkeys']['rp_id'] || [] === $config['passkeys']['origins'])) {
            throw new InvalidConfigurationException('The module "passkeys" needs "passkeys.rp_id", the domain of the site, and "passkeys.origins", the addresses its pages are served from.');
        }

        if (\in_array(Modules::OIDC, $modules, true) && null === $config['oidc']['issuer']) {
            throw new InvalidConfigurationException('The module "oidc" needs "oidc.issuer", the https address clients know the provider by.');
        }

        if (\in_array(Modules::RECOVERY_CODES, $modules, true) && !\in_array(Modules::TOTP, $modules, true)) {
            throw new InvalidConfigurationException('The module "recovery_codes" stands in for the authenticator application: turn on "totp" too.');
        }
    }

    /**
     * @param Config       $config
     * @param list<string> $modules
     */
    private static function stores(ContainerBuilder $container, array $config, array $modules): void
    {
        if (self::STORE_DOCTRINE === $config['store']) {
            $container->register(Transactions::class, DoctrineTransactions::class)
                ->setArguments([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $container->register(BinaryKeysListener::class, BinaryKeysListener::class)->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        } else {
            $container->register(Transactions::class, ImmediateTransactions::class);
        }

        foreach (self::REPOSITORIES as $module => $repositories) {
            if (!\in_array($module, $modules, true)) {
                continue;
            }

            foreach ($repositories as $interface => [$doctrine, $memory]) {
                if (self::STORE_MEMORY === $config['store']) {
                    $container->register($interface, $memory)->addTag('kernel.reset', ['method' => 'reset'])->setPublic(true);
                } elseif (self::STORE_DOCTRINE === $config['store']) {
                    $container->register($interface, $doctrine)
                        ->setArguments([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))])
                        ->setPublic(true);
                } else {
                    throw new InvalidConfigurationException(\sprintf('The store is "doctrine" or "memory", not "%s".', $config['store']));
                }
            }
        }
    }

    /**
     * @param Config $config
     */
    private static function common(ContainerBuilder $container, array $config, Reference $clock): void
    {
        if ('none' === $config['audit']) {
            $container->register(AuditRecorder::class, NullAuditRecorder::class);
        } elseif ('auto' === $config['audit']) {
            $trail = self::hasAuditBundle($container);
            $container->register(AuditRecorder::class, $trail ? AuditBundleRecorder::class : NullAuditRecorder::class)
                ->setArguments($trail ? [new Reference(AuditTrail::class)] : []);
        } else {
            $container->setAlias(AuditRecorder::class, $config['audit']);
        }

        $container->register(Journal::class, Journal::class)
            ->setArguments([new Reference(AuditRecorder::class), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);

        if (class_exists(AbuseReporter::class)) {
            // The reporter is defined by phil/rate-limit-bundle when its channel of abuse is on.
            $container->register(AbuseReports::class, AbuseReports::class)
                ->setArguments([new Reference(AbuseReporter::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('request_stack')])
                ->addTag('kernel.event_listener', ['event' => IdentityEvent::class, 'method' => 'onIdentityEvent'])
                ->addTag('kernel.event_listener', ['event' => LoginFailureEvent::class, 'method' => 'onLoginFailure']);
        }

        KeyAndAttestationServices::secretCipher($container, $config['secrets']);

        $container->register(ChallengeStore::class, SessionChallengeStore::class)->setArguments([new Reference('request_stack')]);

        $container->register(AfterResponse::class, TerminateAfterResponse::class)
            ->setArguments([new Reference('translation.locale_switcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::TERMINATE, 'method' => 'run'])
            ->addTag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'run'])
            ->addTag('kernel.reset', ['method' => 'reset']);

        if (null !== $config['mailer']['from'] && interface_exists(MailerInterface::class)) {
            $container->register(AccountMailer::class, MailerAccountMailer::class)
                ->setArguments([new Reference(self::MAILER_TRANSPORTS), new Reference(self::BODY_RENDERER), new Reference('translator'), $config['mailer']['from'], $config['site_name']]);
        }

        // Decorates the application's own mailer as well, when it names one.
        $container->register(AfterResponseAccountMailer::class, AfterResponseAccountMailer::class)
            ->setDecoratedService(AccountMailer::class, invalidBehavior: ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
            ->setArguments([new Reference(AfterResponseAccountMailer::class.'.inner'), new Reference(AfterResponse::class)]);

        $mailer = new Reference(AccountMailer::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->register(StrengthEstimator::class.' $phil_identity_provider', StrengthEstimator::class);
        $breaches = null;

        if ($config['password']['breach_check']) {
            $breaches = new Definition(BreachChecker::class, [new Definition(PwnedPasswordsSource::class, [new Reference($config['password']['http_client'])])]);
        }

        $container->register(PasswordRules::class, PasswordRules::class)
            ->setArguments([new Reference(StrengthEstimator::class.' $phil_identity_provider'), Score::from($config['password']['min_score']), $breaches]);
        self::passwordSemaphore($container, $config['password']['semaphore']);
        $container->register(LockoutPolicy::class, LockoutPolicy::class)
            ->setArguments([$config['lockout']['threshold'], $config['lockout']['base'], $config['lockout']['max'], $config['lockout']['enabled']]);
        self::accountIdentity($container, $config['accounts']);
        self::loginLimiter($container, $config['login_limiter'], $config['secret'], class_exists(RateLimiterFactory::class));
        $container->register(Accounts::class, Accounts::class)
            ->setArguments([new Reference(AccountRepository::class), new Reference('security.user_password_hasher'), new Reference(PasswordRules::class), new Reference(Journal::class), $clock, new Reference(LockoutPolicy::class), new Reference(Sessions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(AccountIdGenerator::class), new Reference(AddressCanonicalizer::class), new Reference(AfterResponse::class), new Reference(SignInMethods::class), new Reference(GrantRevocation::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true);
        $container->register(SignInMethods::class, SignInMethods::class)
            ->setArguments([new Reference(AccountAddressRepository::class), ...array_map(static fn (string $store): Reference => new Reference($store, ContainerInterface::NULL_ON_INVALID_REFERENCE), [PasskeyRepository::class, SecondFactorRepository::class, LinkedIdentityRepository::class, ClientRepository::class])]);
        $container->register(AccountAddresses::class, AccountAddresses::class)
            ->setArguments([new Reference(AccountAddressRepository::class), new Reference(Journal::class), $clock, new Reference(AddressCanonicalizer::class)])
            ->setPublic(true);
        $container->setParameter(self::PUBLIC_ORIGIN, $config['public_origin']);
        $container->register(LinkOrigin::class, RouterLinkOrigin::class)
            ->setArguments([new Reference('router'), '%'.self::PUBLIC_ORIGIN.'%', '%kernel.debug%']);
        self::registrationLimiter($container, $config['registration'], $config['secret']);
        $container->register(SignedLinks::class, SignedLinks::class)
            ->setArguments([$config['secret'], $clock, $config['links']['verify_lifetime'], $config['links']['reset_lifetime'], self::LINKS_STORED === $config['links']['mode'] ? new Reference(LinkTokenRepository::class) : null, $config['previous_secrets']]);
        $container->register(AccountLinks::class, AccountLinks::class)
            ->setArguments([new Reference(SignedLinks::class), new Reference('router'), new Reference(AccountRepository::class), new Reference(Journal::class), $mailer, new Reference(LinkOrigin::class), new Reference(Transactions::class), new Reference(AfterResponse::class)])
            ->setPublic(true);
    }

    /**
     * The generator of account identifiers and the canonicalizer of addresses, the bundle's or the services named.
     *
     * @param array{id_generator: string, strip_subaddress: bool, canonicalizer: ?string} $accounts
     */
    private static function accountIdentity(ContainerBuilder $container, array $accounts): void
    {
        match ($accounts['id_generator']) {
            self::ID_ULID => $container->register(AccountIdGenerator::class, UlidAccountIdGenerator::class),
            self::ID_UUID_V7 => $container->register(AccountIdGenerator::class, UuidV7AccountIdGenerator::class),
            default => $container->setAlias(AccountIdGenerator::class, $accounts['id_generator']),
        };

        if (null === $accounts['canonicalizer']) {
            $container->register(AddressCanonicalizer::class, EmailCanonicalizer::class)->setArguments([$accounts['strip_subaddress']]);
        } else {
            $container->setAlias(AddressCanonicalizer::class, $accounts['canonicalizer']);
        }
    }

    /**
     * The semaphore over the hashes of the accounts' passwords, by a decorator of the password hasher factory of
     * Symfony Security.
     *
     * @param array{enabled: bool, slots: positive-int, wait: float, lock_factory: ?string} $semaphore
     */
    private static function passwordSemaphore(ContainerBuilder $container, array $semaphore): void
    {
        if (!$semaphore['enabled']) {
            return;
        }

        $locks = null !== $semaphore['lock_factory']
            ? new Reference($semaphore['lock_factory'])
            : new Definition(LockFactory::class, [new Definition(FlockStore::class)]);
        $container->register(PasswordCheckSemaphore::class, PasswordCheckSemaphore::class)
            ->setArguments([$locks, $semaphore['slots'], $semaphore['wait']]);
        $container->register(SemaphorePasswordHasherFactory::class, SemaphorePasswordHasherFactory::class)
            ->setDecoratedService('security.password_hasher_factory')
            ->setArguments([new Reference('.inner'), new Reference(PasswordCheckSemaphore::class)]);
    }

    /**
     * The limiter of the firewall's `login_throttling`, when `login_limiter` is enabled: three counts of the Rate Limiter
     * component in the cache pool named, under the lock factory named. The pool is handed to `RateLimitGuard`, which
     * refuses in the prod environment a pool local to each server unless `single_server` says the application runs on one.
     *
     * @param array{enabled: bool, max_attempts: positive-int, network_max_attempts: positive-int, account_max_attempts: positive-int, interval: string, cache_pool: string, lock_factory: ?string, single_server: bool} $limiter
     * @param bool                                                                                                                                                                                                       $installed whether `symfony/rate-limiter` is there
     *
     * @throws InvalidConfigurationException when it is enabled without the component
     */
    public static function loginLimiter(ContainerBuilder $container, array $limiter, string $secret, bool $installed): void
    {
        if (!$limiter['enabled']) {
            return;
        }

        if (!$installed) {
            throw new InvalidConfigurationException('"login_limiter" needs symfony/rate-limiter: install it, or turn the limiter off.');
        }

        $storage = new Definition(CacheStorage::class, [new Reference($limiter['cache_pool'])]);
        $lock = null === $limiter['lock_factory'] ? null : new Reference($limiter['lock_factory']);
        $factory = static fn (string $count, int $limit): Definition => new Definition(RateLimiterFactory::class, [
            ['id' => 'phil_identity_provider.login.'.$count, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => $limiter['interval']],
            $storage,
            $lock,
        ]);

        $container->register(self::LOGIN_LIMITER, LoginRateLimiter::class)->setArguments([
            $factory('network', $limiter['network_max_attempts']),
            $factory('local', $limiter['max_attempts']),
            $factory('account', $limiter['account_max_attempts']),
            $secret,
        ]);
        $container->setAlias(LoginRateLimiter::class, self::LOGIN_LIMITER);
        RateLimitGuard::watch($container, $limiter['cache_pool'], 'phil_identity_provider.login_limiter.cache_pool', $limiter['single_server'], 'enabled');
    }

    /**
     * The limits of registration, when it is open and `registration.rate_limit` is on: two sliding windows and a token
     * bucket of the Rate Limiter component, in the application's cache pool, under `lock.factory` when it is defined.
     *
     * @param array{enabled: bool, rate_limit: array{enabled: bool, per_ip: array{limit: positive-int, interval: string}, per_address: array{limit: positive-int, interval: string}, resend_delay: string}} $registration
     *
     * @throws InvalidConfigurationException when an interval or the delay is not a duration
     */
    public static function registrationLimiter(ContainerBuilder $container, array $registration, string $secret): void
    {
        $limits = $registration['rate_limit'];

        if (!$registration['enabled'] || !$limits['enabled']) {
            return;
        }

        $storage = new Definition(CacheStorage::class, [new Reference('cache.app')]);
        $lock = new Reference('lock.factory', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $factory = static fn (string $count, array $config): Definition => new Definition(RateLimiterFactory::class, [['id' => 'phil_identity_provider.registration.'.$count] + $config, $storage, $lock]);

        foreach (['per_ip' => $limits['per_ip']['interval'], 'per_address' => $limits['per_address']['interval'], 'resend_delay' => $limits['resend_delay']] as $option => $duration) {
            self::duration('registration.rate_limit.'.('resend_delay' === $option ? $option : $option.'.interval'), $duration);
        }

        $container->register(self::REGISTRATION_LIMITER, RegistrationRateLimiter::class)->setArguments([
            $factory('ip', ['policy' => 'sliding_window', 'limit' => $limits['per_ip']['limit'], 'interval' => $limits['per_ip']['interval']]),
            $factory('address', ['policy' => 'sliding_window', 'limit' => $limits['per_address']['limit'], 'interval' => $limits['per_address']['interval']]),
            $factory('resend', ['policy' => 'token_bucket', 'limit' => 1, 'rate' => ['interval' => $limits['resend_delay'], 'amount' => 1]]),
            $secret,
        ]);
        $container->setAlias(RegistrationRateLimiter::class, self::REGISTRATION_LIMITER);
    }

    /**
     * @throws InvalidConfigurationException when the text is not a positive duration of the Rate Limiter component, such as "15 minutes"
     */
    private static function duration(string $option, string $duration): void
    {
        try {
            $seconds = new DateTimeImmutable('@0')->modify('+'.$duration)->getTimestamp();
        } catch (DateMalformedStringException) {
            $seconds = 0;
        }

        if ($seconds <= 0) {
            throw new InvalidConfigurationException(\sprintf('"%s" is a duration, such as "15 minutes", not "%s".', $option, $duration));
        }
    }

    /**
     * @param Config       $config
     * @param list<string> $modules
     */
    private static function security(ContainerBuilder $container, array $config, array $modules, Reference $clock): void
    {
        $container->register(self::USER_PROVIDER, AccountUserProvider::class)->setArguments([new Reference(AccountRepository::class)]);
        $container->setAlias(AccountUserProvider::class, self::USER_PROVIDER);
        $container->register(self::USER_CHECKER, AccountUserChecker::class)->setArguments([$config['require_verified_email']]);
        $container->setAlias(AccountUserChecker::class, self::USER_CHECKER);
        $container->register(PasswordSignInListener::class, PasswordSignInListener::class)
            ->setArguments([new Reference(Accounts::class), $clock, new Reference('security.password_hasher_factory')])
            ->addTag('kernel.event_listener', ['event' => CheckPassportEvent::class, 'method' => 'onUnknownAccount', 'priority' => 258])
            ->addTag('kernel.event_listener', ['event' => CheckPassportEvent::class, 'method' => 'onCheckPassport', 'priority' => 32])
            ->addTag('kernel.event_listener', ['event' => LoginFailureEvent::class, 'method' => 'onLoginFailure'])
            ->addTag('kernel.event_listener', ['event' => LoginSuccessEvent::class, 'method' => 'onLoginSuccess']);

        if (\in_array(Modules::SESSIONS, $modules, true)) {
            $container->register(Sessions::class, Sessions::class)
                ->setArguments([
                    new Reference(AccountSessionRepository::class),
                    new Reference(Journal::class),
                    $clock,
                    new Reference(AccountMailer::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    \in_array(Modules::OIDC, $modules, true) ? new Reference(GrantRepository::class) : null,
                    $config['sessions']['touch_interval'],
                    new Reference(Transactions::class),
                    new Reference(LogoutNotifier::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    0 === $config['sessions']['idle_timeout'] ? null : $config['sessions']['idle_timeout'],
                    0 === $config['sessions']['max_age'] ? null : $config['sessions']['max_age'],
                    new Reference(AccountRepository::class),
                ])
                ->setPublic(true);
            $container->register(SessionListener::class, SessionListener::class)
                ->setArguments([new Reference(Sessions::class), new Reference('security.token_storage'), new Reference(RememberMeHandlerInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                ->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onRequest', 'priority' => 7])
                ->addTag('kernel.event_listener', ['event' => LoginSuccessEvent::class, 'method' => 'onLoginSuccess', 'priority' => -16])
                // Before Symfony's SessionLogoutListener (priority 0) empties the PHP session that holds the row's id.
                ->addTag('kernel.event_listener', ['event' => LogoutEvent::class, 'method' => 'onLogout', 'priority' => 8]);
        }

        if (\in_array(Modules::STEP_UP, $modules, true)) {
            $container->register(StepUpVoter::class, StepUpVoter::class)
                ->setArguments([
                    $clock,
                    new Reference(SecondFactors::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    new Reference(Passkeys::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    $config['step_up']['lifetime'],
                ])
                ->addTag('security.voter');
            $container->register(self::RE_AUTHENTICATION_ENTRY_POINT, ReAuthenticationEntryPoint::class)->setArguments([new Reference('router')]);
            $container->setAlias(ReAuthenticationEntryPoint::class, self::RE_AUTHENTICATION_ENTRY_POINT);
        }
    }

    /**
     * @param Config       $config
     * @param list<string> $modules
     */
    private static function methods(ContainerBuilder $container, array $config, array $modules, Reference $clock): void
    {
        $journal = new Reference(Journal::class);

        if (\in_array(Modules::PASSKEYS, $modules, true)) {
            $container->register(RelyingParty::class, RelyingParty::class)
                ->setArguments([(string) $config['passkeys']['rp_id'], $config['passkeys']['rp_name'] ?? $config['site_name'], $config['passkeys']['origins'], $config['passkeys']['require_user_verification'], 300_000, KeyAndAttestationServices::attestationPolicy($config['passkeys']['attestation'])]);
            $container->register(Passkeys::class, Passkeys::class)
                ->setArguments([new Reference(RelyingParty::class), new Reference(PasskeyRepository::class), new Reference(AccountRepository::class), new Reference(ChallengeStore::class), $journal, $clock])
                ->setPublic(true);
            $container->register(PasskeyAuthenticator::class, PasskeyAuthenticator::class)
                ->setArguments([new Reference(Passkeys::class), new Reference('security.token_storage'), $config['default_target']]);
        }

        if (\in_array(Modules::TOTP, $modules, true)) {
            $container->register(RecoveryCodes::class, RecoveryCodes::class)->setFactory([RecoveryCodesFactory::class, 'create'])->setArguments([$config['secret'], $config['previous_secrets']]);
            $container->register(SecondFactors::class, SecondFactors::class)
                ->setArguments([new Reference(SecondFactorRepository::class), new Reference(SecretCipher::class), new Reference(RecoveryCodes::class), $journal, $clock, $config['totp']['issuer'] ?? $config['site_name'], $config['totp']['window']])
                ->setPublic(true);
            $container->register(CodeAttempts::class, CodeAttempts::class)
                ->setArguments([new Reference(AccountRepository::class), $journal, $clock, new Definition(LockoutPolicy::class, [$config['totp']['lockout']['threshold'], $config['totp']['lockout']['base'], $config['totp']['lockout']['max']]), new Reference(AccountMailer::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
            $container->register(OneTimeCodeAuthenticator::class, OneTimeCodeAuthenticator::class)
                ->setArguments([new Reference('security.token_storage'), new Reference(SecondFactors::class), new Reference(CodeAttempts::class), new Reference('router'), $config['default_target']]);
            $container->register(SecondFactorListener::class, SecondFactorListener::class)
                ->setArguments([new Reference('security.token_storage'), new Reference(SecondFactors::class), new Reference('router'), $config['open_routes']])
                ->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onRequest', 'priority' => 6])
                // After SessionListener (-16) opened the row of the session.
                ->addTag('kernel.event_listener', ['event' => LoginSuccessEvent::class, 'method' => 'onLoginSuccess', 'priority' => -32]);
        }

        if (\in_array(Modules::SMS, $modules, true)) {
            if (null !== $config['sms']['sender']) {
                $container->setAlias(SmsSender::class, $config['sms']['sender']);
            } elseif (interface_exists(TexterInterface::class)) {
                // A texter on the transports, without the bus the texter `texter` puts the code on when Messenger routes it.
                $container->register(SmsSender::class, NotifierSmsSender::class)->setArguments([new Definition(Texter::class, [new Reference(self::TEXTER_TRANSPORTS), null, new Reference('event_dispatcher', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)]), $config['sms']['from']]);
            } else {
                throw new InvalidConfigurationException('The module "sms" needs the Notifier component and its texter, or "sms.sender", a service implementing SmsSender.');
            }

            $container->register(PhoneVerification::class, PhoneVerification::class)
                ->setArguments([new Reference(SmsSender::class), new Reference(ChallengeStore::class), new Reference(AccountRepository::class), $journal, $clock, $config['sms']['message'], $config['sms']['lifetime'], $config['sms']['attempts']])
                ->setPublic(true);
        }

        if (\in_array(Modules::EXTERNAL, $modules, true)) {
            $container->register(ExternalProviders::class, ExternalProviders::class)->setArguments([new TaggedIteratorArgument('phil_identity_provider.external_provider')]);
            $container->register(ExternalIdentities::class, ExternalIdentities::class)
                ->setArguments([new Reference(LinkedIdentityRepository::class), new Reference(AccountRepository::class), new Reference(PasskeyRepository::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(Accounts::class), $journal, $clock, $config['external']['link_verified_email'], $config['external']['register']])
                ->setPublic(true);
            $container->register(LinkIntents::class, LinkIntents::class)->setArguments([$clock]);
            $container->register(ExternalAuthenticator::class, ExternalAuthenticator::class)
                ->setArguments([new Reference(ExternalProviders::class), new Reference(ExternalIdentities::class), new Reference('security.token_storage'), new Reference('router'), new Reference(LinkIntents::class), $config['default_target'], $config['login_route']]);
        }
    }

    /**
     * @param Config $config
     */
    private static function oidc(ContainerBuilder $container, array $config, Reference $clock): void
    {
        $journal = new Reference(Journal::class);
        $container->register(ProviderSettings::class, ProviderSettings::class)->setArguments([
            $config['oidc']['issuer'],
            SigningAlgorithm::from($config['oidc']['algorithm']),
            $config['oidc']['code_lifetime'],
            $config['oidc']['access_token_lifetime'],
            $config['oidc']['id_token_lifetime'],
            $config['oidc']['refresh_token_lifetime'],
            array_values(array_unique([...ProviderSettings::SCOPES, ...$config['oidc']['extra_scopes']])),
            $config['oidc']['key_activation_delay'],
            $config['oidc']['retired_key_retention'],
            array_map(ClientAuthMethod::from(...), array_values(array_unique($config['oidc']['client_authentication']['methods']))),
            $config['oidc']['client_authentication']['clock_skew'],
            $config['oidc']['client_authentication']['assertion_max_lifetime'],
            $config['oidc']['refresh_token_bound_to_session'],
            $config['oidc']['session_max_age'],
            $config['oidc']['id_token']['acr'],
            $config['oidc']['id_token']['idp'],
            $config['oidc']['id_token']['session_start'],
            SubjectType::from($config['oidc']['subject']['type']),
            $config['oidc']['subject']['salt'],
            $config['oidc']['client_authentication']['legacy_assertion_audiences'],
            $config['oidc']['require_nonce_without_pkce'],
            $config['oidc']['actor_chain_limit'],
            $config['oidc']['token_exchange'],
        ]);

        if (self::KEYS_DATABASE === $config['oidc']['signing_keys']['source']) {
            $container->register(SigningKeys::class, SigningKeys::class)
                ->setArguments([new Reference(SigningKeyRepository::class), new Reference(SecretCipher::class), new Reference(ProviderSettings::class), $clock, new Reference($config['oidc']['lock_factory']), $journal])
                ->setPublic(true);
        }

        KeyAndAttestationServices::signingKeySource($container, $config['oidc']['signing_keys'], $config['oidc']['algorithm'], null !== $config['secrets']['kms_key']);
        $container->register(ClientRegistry::class, ClientRegistry::class)
            ->setArguments([new Reference(ClientRepository::class), $clock, new Reference(ProviderSettings::class), $journal, $config['oidc']['allow_localhost']])
            ->setPublic(true);
        $container->register(GrantRevocation::class, GrantRevocation::class)
            ->setArguments([new Reference(GrantRepository::class), new Reference(ProviderSettings::class)]);
        $container->register(Authorization::class, Authorization::class)
            ->setArguments([new Reference(ClientRepository::class), new Reference(GrantRepository::class), new Reference(ProviderSettings::class), $clock, $journal, new Reference(Delegations::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(SecondFactorRepository::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true);
        $container->register(Tokens::class, Tokens::class)
            ->setArguments([new Reference(ClientRepository::class), new Reference(GrantRepository::class), new Reference(AccountRepository::class), new Reference(SigningKeySource::class), new Reference(ProviderSettings::class), $clock, $journal, new Reference(AccountSessionRepository::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(Sessions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(Delegations::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->setPublic(true);

        self::controller($container, MetadataController::class, [new Reference(ProviderSettings::class), new Reference(SigningKeySource::class), new Reference('router'), 300, $config['oidc']['backchannel_logout']['enabled'], new Reference(Delegations::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        self::controller($container, AuthorizeController::class, [new Reference(Authorization::class), new Reference(Pages::class), new Reference('security.token_storage'), new Reference('router'), $clock, $config['oidc']['issuer'], new Reference('security.helper')]);
        self::controller($container, TokenController::class, [new Reference(Tokens::class), new Reference('router')]);
        $container->registerForAutoconfiguration(ClaimsProvider::class)->addTag(self::CLAIMS_PROVIDER_TAG);
        $container->register(UserClaims::class, UserClaims::class)->setArguments([new TaggedIteratorArgument(self::CLAIMS_PROVIDER_TAG)]);
        self::controller($container, UserinfoController::class, [new Reference(Tokens::class), new Reference(UserClaims::class)]);
        self::controller($container, EndSessionController::class, [new Reference(Tokens::class), new Reference(ClientRegistry::class), new Reference(Pages::class), new Reference('security.helper')]);

        if ($config['oidc']['backchannel_logout']['enabled']) {
            if (!interface_exists(MessageBusInterface::class) || !interface_exists(HttpClientInterface::class)) {
                throw new InvalidConfigurationException('"oidc.backchannel_logout" needs symfony/messenger and symfony/http-client: install them.');
            }

            $container->register(LogoutTokens::class, LogoutTokens::class)
                ->setArguments([new Reference(SigningKeySource::class), new Reference(ProviderSettings::class), $clock]);
            $container->register(LogoutNotifier::class, MessengerLogoutNotifier::class)
                ->setArguments([new Reference($config['oidc']['backchannel_logout']['bus'])]);
            $container->register(SendLogoutTokenHandler::class, SendLogoutTokenHandler::class)
                ->setArguments([new Reference(ClientRepository::class), new Reference(LogoutTokens::class), new Reference($config['oidc']['backchannel_logout']['http_client']), (float) $config['oidc']['backchannel_logout']['timeout']])
                ->addTag('messenger.message_handler', ['handles' => SendLogoutToken::class]);
        }

        if (class_exists(Command::class)) {
            foreach ([CreateClientCommand::class, ListClientsCommand::class, DisableClientCommand::class, ReplaceClientKeysCommand::class] as $command) {
                $container->register($command, $command)->setArguments([new Reference(ClientRegistry::class)])->addTag('console.command');
            }

            if (self::KEYS_DATABASE === $config['oidc']['signing_keys']['source']) {
                $container->register(RotateKeysCommand::class, RotateKeysCommand::class)
                    ->setArguments([new Reference(SigningKeys::class), $config['oidc']['signing_keys']['automatic_rotation']])
                    ->addTag('console.command');
                $container->register(SealSigningKeysCommand::class, SealSigningKeysCommand::class)
                    ->setArguments([new Reference(SigningKeys::class)])
                    ->addTag('console.command');
            }

            if (null !== $config['secrets']['kms_key']) {
                $container->register(SealKeyCommand::class, SealKeyCommand::class)
                    ->setArguments([new Reference(SecretCipher::class), new Definition(SigningAlgorithm::class, [$config['oidc']['algorithm']])->setFactory([SigningAlgorithm::class, 'from'])])
                    ->addTag('console.command');
            }
        }
    }

    /**
     * @param Config       $config
     * @param list<string> $modules
     */
    private static function pages(ContainerBuilder $container, array $config, array $modules): void
    {
        $container->register(KitComponents::class, KitComponents::class)->setArguments([$config['kit_subdirectory']]);
        $container->register(IdentityExtension::class, IdentityExtension::class)
            ->setArguments([new Reference(KitComponents::class), new Reference(Modules::class), $config['password']['strength_meter'], $config['password']['min_score']])
            ->addTag('twig.attribute_extension')
            ->addTag('twig.runtime');
        $container->register(RouteLoader::class, RouteLoader::class)->setArguments([new Reference(Modules::class), '%kernel.environment%'])->addTag('routing.loader');
        $container->register(Pages::class, Pages::class)->setArguments([
            new Reference('twig'),
            new Reference('security.token_storage'),
            new Reference('security.authorization_checker'),
            new Reference('security.csrf.token_manager'),
            new Reference('router'),
            $config['layout'],
            \in_array(Modules::STEP_UP, $modules, true) ? $config['step_up']['attribute'] : 'IS_AUTHENTICATED_FULLY',
        ]);
        $pages = new Reference(Pages::class);
        $optional = static fn (string $id): Reference => new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);

        self::controller($container, AuthenticatorRouteController::class, []);
        self::controller($container, AccountController::class, [$pages, new Reference(Accounts::class), new Reference(AccountLinks::class), new Reference(Modules::class), $config['registration']['enabled'], $optional(self::REGISTRATION_LIMITER), $optional(Passkeys::class), $optional(AbuseReports::class), new Reference(SignInMethods::class)]);

        if (\in_array(Modules::PASSKEYS, $modules, true)) {
            self::controller($container, PasskeyController::class, [$pages, new Reference(Passkeys::class)]);
        }

        if (\in_array(Modules::TOTP, $modules, true)) {
            self::controller($container, TotpController::class, [$pages, new Reference(SecondFactors::class), $optional(Passkeys::class), \in_array(Modules::RECOVERY_CODES, $modules, true)]);
        }

        if (\in_array(Modules::LOGIN_LINK, $modules, true)) {
            self::controller($container, LoginLinkController::class, [$pages, new Reference(AccountRepository::class), new Reference(LoginLinkHandlerInterface::class), new Reference(Journal::class), $optional(AccountMailer::class), new Reference(LinkOrigin::class), new Reference(AfterResponse::class), new Reference('request_stack')]);
            $container->register(LoginLinkIntentListener::class, LoginLinkIntentListener::class)
                ->setArguments([$pages])
                ->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'method' => 'onRequest', 'priority' => LoginLinkIntentListener::PRIORITY]);
        }

        if (\in_array(Modules::SMS, $modules, true)) {
            self::controller($container, PhoneController::class, [$pages, new Reference(PhoneVerification::class)]);
        }

        if (\in_array(Modules::SESSIONS, $modules, true)) {
            self::controller($container, SessionController::class, [$pages, new Reference(Sessions::class), $optional(Authorization::class)]);
        }

        if (\in_array(Modules::ACTIVITY, $modules, true)) {
            self::controller($container, ActivityController::class, [$pages, new Reference(RecentActivity::class), $optional(Sessions::class)]);
        }

        if (\in_array(Modules::STEP_UP, $modules, true)) {
            self::controller($container, StepUpController::class, [$pages, $optional(Passkeys::class), $optional(SecondFactors::class), $config['login_route'], $optional(ExternalIdentities::class)]);
        }

        if (\in_array(Modules::EXTERNAL, $modules, true)) {
            self::controller($container, ExternalController::class, [$pages, new Reference(ExternalProviders::class), new Reference(ExternalIdentities::class), new Reference('router'), new Reference(LinkIntents::class)]);
        }

        if (class_exists(Command::class) && \in_array(Modules::TOTP, $modules, true)) {
            $container->register(SealTotpSecretsCommand::class, SealTotpSecretsCommand::class)->setArguments([new Reference(SecondFactors::class)])->addTag('console.command');
        }

        if (class_exists(Command::class)) {
            $container->register(PurgeCommand::class, PurgeCommand::class)
                ->setArguments([new Reference($config['clock']), $optional(GrantRepository::class), $optional(AccountSessionRepository::class), $optional(LinkTokenRepository::class)])
                ->addTag('console.command');
        }
    }

    /**
     * @param list<mixed> $arguments
     */
    private static function controller(ContainerBuilder $container, string $class, array $arguments): void
    {
        $container->register($class, $class)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
    }
}
