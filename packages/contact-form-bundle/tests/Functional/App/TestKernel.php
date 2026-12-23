<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Tests\Functional\App;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application as small as the bundle needs: FrameworkBundle with forms, the validator, the translator in `fr`, a
 * mailer that sends nowhere — `SendEmailMessage` routed to an asynchronous transport in memory, as an application that
 * queues its emails does — and a cache; TwigBundle; the spam protection with a proof of work of 4 bits and no
 * minimum filling time; the contact page under `/contact`.
 *
 * The environment `global_from` sends without a sender of the bundle, from the Mailer's global `From` header;
 * `global_from_transports` does the same through two named transports; `no_sender` has neither.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** The environment whose forms are protected from CSRF as the Flex recipe of Symfony does: sessions, `submit` stateless. */
    public const string CSRF = 'csrf';

    /** The global sender of the site, which the Mailer adds to every email without a `From`. */
    public const string GLOBAL_FROM = 'Site <site@example.com>';

    /** @var array<string, array<string, mixed>> */
    private const array MAILERS = [
        'global_from' => ['dsn' => 'null://null', 'headers' => ['From' => self::GLOBAL_FROM]],
        'global_from_transports' => ['transports' => ['main' => 'null://null', 'backup' => 'null://null'], 'headers' => ['From' => self::GLOBAL_FROM]],
    ];

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-contact-form-bundle-test/'.hash('xxh128', __DIR__).'/'.$this->environment.'/cache';
    }

    #[Override]
    public function getShareDir(): string
    {
        return sys_get_temp_dir().'/phil-contact-form-bundle-test/'.hash('xxh128', __DIR__).'/'.$this->environment.'/share';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-contact-form-bundle-test/'.hash('xxh128', __DIR__).'/'.$this->environment.'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'a test secret of sixteen bytes',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'form' => ['csrf_protection' => self::CSRF === $this->environment ? ['token_id' => 'submit'] : false],
            'csrf_protection' => self::CSRF === $this->environment ? ['stateless_token_ids' => ['submit']] : false,
            'session' => ['enabled' => self::CSRF === $this->environment, 'storage_factory_id' => 'session.storage.factory.mock_file'],
            'validation' => true,
            'translator' => ['fallbacks' => ['fr']],
            'default_locale' => 'fr',
            'mailer' => self::MAILERS[$this->environment] ?? ['dsn' => 'null://null'],
            'messenger' => [
                'transports' => ['async' => 'in-memory://'],
                'routing' => [SendEmailMessage::class => 'async'],
            ],
        ]);
        $container->services()->set('logger', NullLogger::class);
        $container->services()->set(SentMessages::class)->tag('kernel.event_subscriber')->public();
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('phil_spam_protection', ['timing' => ['minimum' => 0, 'maximum' => 600], 'proof_of_work' => 4]);
        $container->extension('phil_contact_form', [
            ...(isset(self::MAILERS[$this->environment]) || 'no_sender' === $this->environment ? [] : ['sender' => 'contact@example.com']),
            'recipients' => ['info@example.com'],
            'subject_prefix' => '[Contact] ',
            'consent' => ['text' => 'Écrivez-moi au sujet de vos offres <spéciales>.', 'version' => '2026-12'],
        ]);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/../../../config/routes.php')->prefix('/contact');
    }
}
