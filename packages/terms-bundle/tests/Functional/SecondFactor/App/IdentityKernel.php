<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Functional\SecondFactor\App;

use Override;
use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\IdentityProviderServices;
use Phil\IdentityProviderBundle\Infrastructure\Security\OneTimeCodeAuthenticator;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasskeyAuthenticator;
use Phil\TermsBundle\Tests\Unit\Fixture\KitRecipes;
use Phil\TermsBundle\Tests\Unit\Fixture\ListedMembers;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\KeyManagement\KeyLoader\InMemoryKeyLoader;
use Symfony\Component\KeyManagement\Local\SodiumKms;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application whose accounts come from phil/identity-provider-bundle, with an authenticator application and
 * passkeys, whose members must accept the terms, and which signs them in to a client by OpenID Connect. The gate keeps
 * its default settings.
 */
final class IdentityKernel extends Kernel
{
    use MicroKernelTrait;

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

    public function page(): Response
    {
        return new Response('a page of the site');
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-terms-bundle-second-factor-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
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

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('app.members', ListedMembers::class);
        $services->set('test.kms', SodiumKms::class)->args([new Definition(InMemoryKeyLoader::class, [['identity' => 'a key of the tests, of 32 bytes.']])]);
        $services->alias('key_management.encrypter', 'test.kms');
        $services->alias('key_management.decrypter', 'test.kms');

        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///%kernel.cache_dir%/identity.sqlite'], 'orm' => []]);
        $container->extension('twig', ['strict_variables' => true, 'paths' => [KitRecipes::install(KitRecipes::PHIL, '', $this->root(), ['card'])]]);
        $container->extension('twig_component', ['anonymous_template_directory' => 'components/', 'defaults' => []]);

        $container->extension('security', [
            'password_hashers' => [AccountUser::class => 'plaintext'],
            'providers' => ['accounts' => ['id' => IdentityProviderServices::USER_PROVIDER]],
            'firewalls' => ['main' => [
                'lazy' => true,
                'provider' => 'accounts',
                'user_checker' => IdentityProviderServices::USER_CHECKER,
                'form_login' => ['login_path' => 'app_login', 'check_path' => 'app_login', 'enable_csrf' => false, 'default_target_path' => '/home'],
                'custom_authenticators' => [PasskeyAuthenticator::class, OneTimeCodeAuthenticator::class],
                'entry_point' => 'form_login',
                're_authentication_entry_point' => IdentityProviderServices::RE_AUTHENTICATION_ENTRY_POINT,
                'logout' => ['path' => 'app_logout'],
            ]],
        ]);

        $container->extension('phil_identity_provider', [
            'site_name' => 'Example',
            'modules' => ['passkeys' => true, 'totp' => true, 'recovery_codes' => true, 'oidc' => true],
            'login_route' => 'app_login',
            'default_target' => '/home',
            'mailer' => ['from' => 'accounts@example.com'],
            'passkeys' => ['rp_id' => 'localhost', 'origins' => ['http://localhost']],
            'oidc' => ['issuer' => 'http://localhost', 'allow_localhost' => true],
            'secrets' => ['kms_key' => 'identity'],
            'audit' => 'none',
        ]);

        $container->extension('phil_terms', [
            'policies' => ['terms' => []],
            'stable_identifiers' => true,
            'member_source' => 'app.members',
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('app_login', '/login')->controller($this->page(...));
        $routes->add('app_logout', '/logout');
        $routes->add('app_home', '/home')->controller($this->page(...));
        $routes->import('.', 'phil_identity_provider');
        $routes->import('@PhilTermsBundle/config/routes/pages.php')->prefix('/terms');
    }
}
