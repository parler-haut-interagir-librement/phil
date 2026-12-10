<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Functional\App;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;

/**
 * An application as small as the module needs: FrameworkBundle, DoctrineBundle on an in-memory SQLite database,
 * the core of commerce and the module — or the module without the core, when a test asks for it. With mail, the codes
 * are sent through Mailer, its emails queued in a Messenger transport that serializes them.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(string $environment, bool $debug, private readonly bool $withCore = true, private readonly bool $withMail = false)
    {
        parent::__construct($environment, $debug);
    }

    /**
     * Replaces the trait's own, which reads `config/bundles.php` only.
     */
    private function getBundlesPath(): string
    {
        return __DIR__.'/config/'.($this->withCore ? 'bundles.php' : 'bundles-without-core.php');
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/phil-commerce-stored-value-bundle-test/'.$this->variant().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/phil-commerce-stored-value-bundle-test/'.$this->variant().'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);

        // Nothing the tests do is meant to be logged; the default logger would print it.
        $container->services()->set('logger', NullLogger::class);

        if ($this->withCore) {
            $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);
        }

        if ($this->withMail) {
            $container->extension('framework', [
                'mailer' => ['dsn' => 'null://null'],
                'messenger' => [
                    'transports' => ['async' => 'in-memory://?serialize=true'],
                    'routing' => [SendEmailMessage::class => 'async'],
                ],
            ]);
            $container->extension('phil_commerce_stored_value', ['code_mail' => ['enabled' => true, 'from' => 'shop@example.com', 'shop' => 'Le Gnome']]);
        }
    }

    private function variant(): string
    {
        return ($this->withCore ? 'core' : 'alone').($this->withMail ? '-mail' : '');
    }
}
