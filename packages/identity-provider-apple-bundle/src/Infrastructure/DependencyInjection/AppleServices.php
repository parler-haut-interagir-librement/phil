<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Infrastructure\DependencyInjection;

use Phil\IdentityProviderAppleBundle\Application\AppleClaims;
use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\AppleSignIn;
use Phil\IdentityProviderAppleBundle\Application\AppleTokenVerifier;
use Phil\IdentityProviderAppleBundle\Application\ClientSecret;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\LinkedSessions;
use Phil\IdentityProviderAppleBundle\Application\NotificationReader;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceiver;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Application\ReplayGuard;
use Phil\IdentityProviderAppleBundle\Application\SignInAttempts;
use Phil\IdentityProviderAppleBundle\Infrastructure\Federation\AppleProvider;
use Phil\IdentityProviderAppleBundle\Infrastructure\Http\NotificationController;
use Phil\IdentityProviderAppleBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\IdentityProviderAppleBundle\Infrastructure\Signing\PemTeamKey;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkedIdentityRepository;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcClient;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;

/**
 * The services of the bundle, from its processed configuration.
 *
 * @phpstan-type Notifications array{enabled: bool, audiences: list<string>, max_age: int, unlink_on_consent_revoked: bool, unlink_on_account_delete: bool, lock_factory: string}
 * @phpstan-type Config array{services_id: string, team_id: string, key_id: string, team_key: ?string, team_key_service: ?string, scopes: list<string>, clock_skew: int, attempt_lifetime: int, cache_pool: string, http_client: ?string, clock: string, notifications: Notifications}
 */
final readonly class AppleServices
{
    public const string ALIAS = 'phil_identity_provider_apple';

    /** The tag of the federated providers of `phil/identity-provider-bundle`. */
    public const string PROVIDER_TAG = 'phil_identity_provider.external_provider';

    public const string TRANSPORT = self::ALIAS.'.transport';

    public const string DISCOVERY = self::ALIAS.'.discovery';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $clock = new Reference($config['clock']);
        $pool = new Reference($config['cache_pool']);
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $client = new Definition(SafeHttpClient::class, [
            null === $config['http_client'] ? null : new Reference($config['http_client']),
            new Definition(Limits::class)->setFactory([SafeHttpTransport::class, 'limits']),
        ]);
        $container->register(self::TRANSPORT, SafeHttpTransport::class)->setArguments([$client])->addTag('kernel.reset', ['method' => 'reset']);
        $transport = new Reference(self::TRANSPORT);

        $container->register(self::DISCOVERY, OidcDiscovery::class)
            ->setArguments([$transport, $pool, AppleSettings::DISCOVERY_URL, AppleSettings::ISSUER, 86_400, self::ALIAS.'.discovery', ['authorization_endpoint', 'token_endpoint']])
            ->addTag('kernel.reset', ['method' => 'reset']);

        $container->register(AppleSettings::class, AppleSettings::class)->setArguments([
            $config['services_id'],
            $config['team_id'],
            $config['key_id'],
            $config['scopes'],
            $config['clock_skew'],
            $config['attempt_lifetime'],
        ]);
        $settings = new Reference(AppleSettings::class);

        if (null === $config['team_key_service']) {
            $container->register(PemTeamKey::class, PemTeamKey::class)->setArguments([$config['team_key']]);
            $container->setAlias(TeamKeyInterface::class, PemTeamKey::class);
        } else {
            $container->setAlias(TeamKeyInterface::class, $config['team_key_service']);
        }

        $container->register(AppleKeys::class, AppleKeys::class)->setArguments([$transport, $pool, $clock, $logger]);
        $container->register(AppleTokenVerifier::class, AppleTokenVerifier::class)->setArguments([new Reference(AppleKeys::class)]);

        $container->register(AppleSignIn::class, AppleSignIn::class)->setArguments([
            new Reference(self::DISCOVERY),
            new Definition(OidcClient::class, [$transport, new Reference(self::DISCOVERY), $config['services_id'], new Definition(ClientSecret::class, [$settings, new Reference(TeamKeyInterface::class), $clock])]),
            new Reference(AppleTokenVerifier::class),
            new Definition(OidcIdToken::class, [$clock, $config['clock_skew']]),
            $settings,
            new Definition(AppleClaims::class, [$settings]),
            new Definition(SignInAttempts::class, [$pool, $config['attempt_lifetime']]),
            $clock,
            $logger,
        ]);
        $container->register(AppleProvider::class, AppleProvider::class)
            ->setArguments([new Reference(AppleSignIn::class), $settings, $clock])
            ->addTag(self::PROVIDER_TAG);

        $container->register(NotificationController::class, NotificationController::class)
            ->setArguments([$config['notifications']['enabled'] ? self::receiver($container, $config) : null])
            ->addTag('controller.service_arguments')
            ->setPublic(true);
    }

    /**
     * @param Config $config
     */
    private static function receiver(ContainerBuilder $container, array $config): Reference
    {
        $notifications = $config['notifications'];
        $pool = new Reference($config['cache_pool']);

        $container->register(NotificationSettings::class, NotificationSettings::class)->setArguments([
            [] === $notifications['audiences'] ? [$config['services_id']] : $notifications['audiences'],
            $notifications['max_age'],
            $notifications['unlink_on_consent_revoked'],
            $notifications['unlink_on_account_delete'],
            $config['clock_skew'],
        ]);
        $settings = new Reference(NotificationSettings::class);

        $container->register(NotificationReceiver::class, NotificationReceiver::class)->setArguments([
            new Definition(NotificationReader::class, [new Reference(AppleTokenVerifier::class), $settings, new Reference($config['clock'])]),
            new Definition(ReplayGuard::class, [$pool, new Reference($notifications['lock_factory']), $notifications['max_age']]),
            new Definition(LinkedSessions::class, [
                new Reference(LinkedIdentityRepository::class),
                new Reference(AccountRepository::class),
                new Reference(Sessions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]),
            $settings,
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]);

        return new Reference(NotificationReceiver::class);
    }
}
