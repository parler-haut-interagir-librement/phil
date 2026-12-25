<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\Sites;

use Override;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\Authentication\RememberMe\InMemoryTokenProvider;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Several sites in one application: four shop hosts under `shop.test`, whose session cookie they share, so that only
 * the bundle keeps an account signed in on one shop from being signed in on another. `general` includes the
 * catalogue of `rose`; `tavern` stands alone. SecurityBundle signs in the account named by `X-Login`, from a memory
 * provider the bundle scopes; `/admin` has a firewall of its own, and `/api` a stateless one.
 * Three firewalls remember their accounts: `main` in signed cookies; `/staff`, whose accounts have a provider for each
 * shop, in stored tokens; `/desk` through a handler of the application. Mail is sent through a queue, and each shop sends it its own way.
 */
final class SitesKernel extends Kernel
{
    use MicroKernelTrait;

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    /**
     * Beside the kernel, out of a `config/` directory, where the kernel would write its configuration reference.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/bundles.php';
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-bundle-test/sites/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-tenancy-bundle-test/sites/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file', 'cookie_domain' => '.shop.test'],
            'mailer' => ['transports' => ['main' => 'null://null', 'rose_smtp' => 'null://null']],
            'messenger' => [
                'transports' => ['async' => 'in-memory://'],
                'routing' => [SendEmailMessage::class => 'async'],
                'buses' => ['messenger.bus.default' => ['middleware' => [TenantMiddleware::class]]],
            ],
        ]);

        $container->extension('security', [
            'providers' => [
                'members' => ['memory' => ['users' => ['ana' => ['roles' => ['ROLE_USER']]]]],
                // The same identifier in both, for two people.
                'rose_staff' => ['memory' => ['users' => ['bob' => ['roles' => ['ROLE_USER']]]]],
                'tavern_staff' => ['memory' => ['users' => ['bob' => ['roles' => ['ROLE_USER']]]]],
                'staff' => ['id' => 'phil_tenancy.user_provider.staff'],
            ],
            'firewalls' => [
                'admin' => ['pattern' => '^/admin', 'lazy' => true, 'provider' => 'members', 'custom_authenticators' => [HeaderAuthenticator::class]],
                'api' => ['pattern' => '^/api', 'stateless' => true, 'provider' => 'members', 'custom_authenticators' => [HeaderAuthenticator::class]],
                'staff' => ['pattern' => '^/staff', 'lazy' => true, 'provider' => 'staff', 'custom_authenticators' => [HeaderAuthenticator::class], 'remember_me' => ['name' => 'STAFF', 'domain' => '.shop.test', 'token_provider' => 'app.remember_me_tokens'], 'logout' => ['path' => '/staff/logout']],
                'desk' => ['pattern' => '^/desk', 'lazy' => true, 'provider' => 'members', 'custom_authenticators' => [HeaderAuthenticator::class], 'remember_me' => ['name' => 'DESK', 'domain' => '.shop.test', 'service' => 'app.remember_me_handler']],
                'main' => ['remember_me' => ['domain' => '.shop.test', 'secret' => ['current', 'former']], 'lazy' => true, 'provider' => 'members', 'custom_authenticators' => [HeaderAuthenticator::class]],
            ],
            'access_control' => [['path' => '^/account', 'roles' => 'ROLE_USER']],
        ]);

        $container->extension('phil_tenancy', [
            'hosts' => ['general.shop.test' => 'general', 'rose.shop.test' => 'rose', 'tavern.shop.test' => 'tavern'],
            'shops' => ['general' => ['includes' => ['rose']]],
            'authentication' => [
                'user_providers' => ['security.user.provider.concrete.members'],
                'tenant_user_providers' => ['staff' => ['tenants' => ['rose' => 'security.user.provider.concrete.rose_staff', 'tavern' => 'security.user.provider.concrete.tavern_staff']]],
            ],
            'mailer' => [
                'platform_sender' => 'Shops <mail@platform.test>',
                'tenants' => [
                    'rose' => ['transport' => 'rose_smtp', 'sender' => 'Rose <hello@rose.test>'],
                    'tavern' => ['name' => 'The Tavern', 'reply_to' => 'tavern@mail.test'],
                ],
            ],
        ]);

        $services = $container->services();
        $services->defaults()->autowire();
        $services->set('logger', NullLogger::class);
        $services->set(HeaderAuthenticator::class);
        $services->set('app.remember_me_tokens', InMemoryTokenProvider::class)->public();
        $services->set('app.remember_me_handler', PlainRememberMeHandler::class)->args([service('security.user.provider.concrete.members'), service('request_stack')]);
        $services->set(SitesController::class)->tag('controller.service_arguments')->public();
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('whoami', '/whoami')->controller([SitesController::class, 'whoami']);
        $routes->add('account', '/account')->controller([SitesController::class, 'whoami']);
        $routes->add('admin', '/admin/whoami')->controller([SitesController::class, 'whoami']);
        $routes->add('api', '/api/whoami')->controller([SitesController::class, 'whoami']);
        $routes->add('staff', '/staff/whoami')->controller([SitesController::class, 'whoami']);
        $routes->add('staff_logout', '/staff/logout');
        $routes->add('desk', '/desk/whoami')->controller([SitesController::class, 'whoami']);
        $routes->add('mail', '/mail')->controller([SitesController::class, 'mail']);
        $routes->add('catalogues', '/catalogues')->controller([SitesController::class, 'catalogues']);
    }
}
