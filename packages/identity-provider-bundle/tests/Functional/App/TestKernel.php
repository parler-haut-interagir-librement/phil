<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional\App;

use FilesystemIterator;
use Override;
use Phil\AuditBundle\PhilAuditBundle;
use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\IdentityProviderServices;
use Phil\IdentityProviderBundle\Infrastructure\Security\ExternalAuthenticator;
use Phil\IdentityProviderBundle\Infrastructure\Security\OneTimeCodeAuthenticator;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasskeyAuthenticator;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\JsonFields;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\MemoryActivity;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingSms;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use Psr\Log\NullLogger;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\KeyManagement\KeyLoader\InMemoryKeyLoader;
use Symfony\Component\KeyManagement\Local\SodiumKms;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * An application as small as the bundle needs, with every module on: FrameworkBundle with sessions, CSRF, the mailer
 * and the translator; DoctrineBundle on SQLite; TwigBundle and TwigComponentBundle with the recipes of the kit copied
 * where `ux:install` puts them; Symfony Security with the bundle's provider, checker, authenticators and
 * re-authentication entry point beside a sign-in form and sign-in links; a gateway that keeps text messages; a
 * federated provider that answers at once.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** The recipes the templates of the bundle call. */
    public const array RECIPES = ['alert', 'button', 'card', 'field', 'input'];

    /**
     * @param array<string, mixed>      $identity   more of the bundle's configuration
     * @param array<string, mixed>      $framework  more of FrameworkBundle's configuration
     * @param array<string, mixed>|null $audit      the configuration of phil/audit-bundle; `null`, it is not registered
     * @param array<string, mixed>      $firewall   what the firewall has besides
     * @param bool                      $auditFirst whether phil/audit-bundle is registered before every other bundle, or after them all
     */
    public function __construct(
        string $environment = 'test',
        bool $debug = true,
        private readonly array $identity = [],
        private readonly array $framework = [],
        private readonly ?array $audit = null,
        private readonly bool $auditFirst = false,
        private readonly array $firewall = [],
    ) {
        parent::__construct($environment, $debug);
    }

    /**
     * @return array<class-string, array<string, bool>>
     */
    private function getBundlesDefinition(): array
    {
        /** @var array<class-string, array<string, bool>> $bundles */
        $bundles = require __DIR__.'/config/bundles.php';
        $audit = null === $this->audit ? [] : [PhilAuditBundle::class => ['all' => true]];

        return $this->auditFirst ? $audit + $bundles : $bundles + $audit;
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->root().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    public function login(Request $request, AuthenticationUtils $utils): Response
    {
        $error = $utils->getLastAuthenticationError();

        return new Response(\sprintf(
            '<form method="post" action="/login"><p class="error">%s</p><input name="_username" value="%s"><input name="_password" type="password"><input type="hidden" name="_csrf_token" value="%s"><button>Sign in</button></form>',
            $error instanceof AuthenticationException ? htmlspecialchars($error->getMessageKey(), \ENT_QUOTES) : '',
            htmlspecialchars($utils->getLastUsername(), \ENT_QUOTES),
            '',
        ));
    }

    public function home(): Response
    {
        return new Response('home');
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-identity-provider-bundle-test/'.hash('xxh128', __DIR__.serialize($this->identity).serialize($this->framework).serialize([$this->audit, $this->auditFirst, $this->firewall]));
    }

    private function installRecipes(): string
    {
        $target = $this->root().'/templates/components';
        $kit = array_find(
            [__DIR__.'/../../../../ux-kit-bundle', __DIR__.'/../../../../../vendor/phil/ux-kit-bundle'],
            static fn (string $directory): bool => is_file($directory.'/manifest.json'),
        ) ?? __DIR__.'/../../../vendor/phil/ux-kit-bundle';

        foreach (self::RECIPES as $recipe) {
            $source = $kit.'/'.$recipe.'/templates/components';

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
                \assert($file instanceof SplFileInfo);
                $copy = $target.substr($file->getPathname(), \strlen($source));

                if (!is_dir(\dirname($copy))) {
                    mkdir(\dirname($copy), recursive: true);
                }

                copy($file->getPathname(), $copy);
            }
        }

        return $this->root().'/templates';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', $this->framework + [
            'secret' => 'a secret of the test application, long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'mailer' => ['dsn' => 'null://null'],
        ]);
        $container->services()->set('logger', NullLogger::class);
        $container->services()->set('clock', MockClock::class)->public();
        $container->services()->set('test.sms', RecordingSms::class)->public();
        $container->services()->set('test.activity', MemoryActivity::class)->args([new Reference('clock')])->public();
        $container->services()->set(FakeProvider::class)->tag('phil_identity_provider.external_provider');
        // The reporter phil/rate-limit-bundle defines, without the rest of that bundle.
        $container->services()->set(AbuseReporter::class)->args([null, new Reference('event_dispatcher')]);
        // A key of the tests, the TOTP secrets being always encrypted.
        $container->services()->set('test.kms', SodiumKms::class)->args([new Definition(InMemoryKeyLoader::class, [['identity' => 'a key of the tests, of 32 bytes.']])]);
        $container->services()->alias('key_management.encrypter', 'test.kms');
        $container->services()->alias('key_management.decrypter', 'test.kms');
        $container->services()->set('test.abuse', RecordedAbuse::class)->tag('kernel.event_listener', ['event' => AbuseDetected::class])->public();

        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/identity.sqlite'],
            'orm' => [],
        ]);
        $container->extension('twig', ['strict_variables' => true, 'paths' => [$this->installRecipes()]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);

        $container->extension('security', [
            'password_hashers' => [AccountUser::class => 'plaintext'],
            'providers' => ['accounts' => ['id' => IdentityProviderServices::USER_PROVIDER]],
            'firewalls' => ['main' => [
                'lazy' => true,
                'provider' => 'accounts',
                'user_checker' => IdentityProviderServices::USER_CHECKER,
                'form_login' => ['login_path' => 'app_login', 'check_path' => 'app_login', 'enable_csrf' => false, 'default_target_path' => '/home'],
                'login_link' => ['check_route' => 'phil_identity_provider_login_link_check', 'signature_properties' => ['userIdentifier', 'passwordChangedAt'], 'lifetime' => 600, 'max_uses' => 1],
                'custom_authenticators' => [PasskeyAuthenticator::class, OneTimeCodeAuthenticator::class, ExternalAuthenticator::class],
                'entry_point' => 'form_login',
                're_authentication_entry_point' => IdentityProviderServices::RE_AUTHENTICATION_ENTRY_POINT,
                'logout' => ['path' => 'app_logout'],
            ] + $this->firewall],
        ]);

        if (null !== $this->audit) {
            $container->services()->set('test.audit_serializer', JsonFields::class);
            $container->extension('phil_audit', $this->audit);
        }

        $container->extension('phil_identity_provider', array_replace_recursive([
            'site_name' => 'Example',
            'modules' => ['passkeys' => true, 'totp' => true, 'recovery_codes' => true, 'login_link' => true, 'sms' => true, 'external' => true, 'oidc' => true],
            'login_route' => 'app_login',
            'default_target' => '/home',
            'open_routes' => ['app_logout'],
            'mailer' => ['from' => 'accounts@example.com'],
            'passkeys' => ['rp_id' => 'localhost', 'origins' => ['http://localhost']],
            'sms' => ['sender' => 'test.sms'],
            'oidc' => ['issuer' => 'http://localhost', 'allow_localhost' => true],
            'secrets' => ['kms_key' => 'identity'],
            'audit' => 'none',
        ], $this->identity));
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('app_login', '/login')->controller('kernel::login');
        $routes->add('app_logout', '/logout');
        $routes->add('app_home', '/home')->controller('kernel::home');
        $routes->import('.', 'phil_identity_provider');
    }
}
