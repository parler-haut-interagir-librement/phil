<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Functional\App;

use Override;
use Phil\AgeGateBundle\Infrastructure\Security\AgeGateVoter;
use Psr\EventDispatcher\EventDispatcherInterface as PsrEventDispatcherInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

/**
 * An application as small as the bundle needs: FrameworkBundle with sessions, CSRF protection and the translator,
 * SecurityBundle with a firewall nobody signs in to, Twig, the answer to the form under /age, the page of a table that
 * shows its content, a refusal or the form, and a page that asks the voter.
 */
final class TestKernel extends Kernel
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
        return $this->root().'/cache/'.$this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->root().'/log';
    }

    public function table(Environment $twig, int $age): Response
    {
        return new Response($twig->render('table.html.twig', ['minimum_age' => $age]));
    }

    public function locked(AuthorizationCheckerInterface $authorization, int $age): Response
    {
        if (!$authorization->isGranted(AgeGateVoter::ATTRIBUTE, $age)) {
            throw new AccessDeniedHttpException('The age gate is closed.');
        }

        return new Response('open');
    }

    private function root(): string
    {
        return sys_get_temp_dir().'/phil-age-gate-bundle-test/'.hash('xxh128', __DIR__);
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret that is long enough',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true],
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'translator' => ['fallbacks' => ['en']],
        ]);
        $container->extension('security', [
            'providers' => ['nobody' => ['memory' => ['users' => []]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'nobody']],
        ]);
        $container->extension('twig', ['strict_variables' => true, 'default_path' => __DIR__.'/templates']);
        $container->extension('phil_age_gate', ['thresholds' => [13, 14, 16, 18]]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        // An application requires FrameworkBundle, and with it the event dispatcher, in production; installed on its
        // own, the bundle has them in development only, which the container takes as absent.
        $services->set('event_dispatcher', EventDispatcher::class)->public()->tag('event_dispatcher.dispatcher', ['name' => 'event_dispatcher']);
        $services->alias(EventDispatcherInterface::class, 'event_dispatcher');
        $services->alias(PsrEventDispatcherInterface::class, 'event_dispatcher');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 3).'/config/routes.php')->prefix('/age');
        $routes->add('table', '/tables/{age}')->controller('kernel::table')->requirements(['age' => '\d+']);
        $routes->add('locked', '/locked/{age}')->controller('kernel::locked')->requirements(['age' => '\d+']);
    }
}
