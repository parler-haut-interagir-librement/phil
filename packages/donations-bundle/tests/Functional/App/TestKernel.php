<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional\App;

use Override;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients;
use Phil\DonationsBundle\Tests\Unit\Fixture\Donors;
use Phil\ReceiptEmail\Application\DonationReceipts;
use Phil\ReceiptEmail\Application\ReceiptEmails;
use Phil\ReceiptEmail\Infrastructure\Messenger\SendDonationReceipt;
use Phil\ReceiptEmail\Infrastructure\Messenger\SendDonationReceiptHandler;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * A shop that takes donations on an in-memory SQLite database, without the parts a test leaves out.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public const array CHARITY = [
        'name' => 'Relief Fund',
        'address' => ['1 Charity Lane'],
        'registration_number' => '123456789 RR 0001',
        'issued_in' => 'Montréal',
        'signatory' => 'Grace Hopper',
        'time_zone' => 'America/Toronto',
    ];

    /**
     * @param array<string, mixed> $donations   the `phil_donations` configuration, besides its funds
     * @param string               $environment one of those of `config/bundles.php`, `no_mailer` besides
     */
    public function __construct(
        private readonly array $donations = [],
        string $environment = 'test',
    ) {
        parent::__construct($environment, true);
    }

    private function getBundlesPath(): string
    {
        return __DIR__.'/config/bundles.php';
    }

    #[Override]
    public function getProjectDir(): string
    {
        // Outside the repository: the kernel writes the reference of its configuration under config/ of its project.
        return $this->varDir().'/project';
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->varDir().'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->varDir().'/log';
    }

    private function varDir(): string
    {
        return sys_get_temp_dir().'/phil-donations-bundle-test/'.hash('xxh128', __DIR__.json_encode([$this->donations, $this->environment], \JSON_THROW_ON_ERROR));
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $framework = [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'translator' => $this->has('translator') ? ['default_path' => __DIR__, 'fallbacks' => ['en']] : ['enabled' => false],
            'messenger' => ['enabled' => false],
            'mailer' => ['enabled' => false],
            'scheduler' => ['enabled' => $this->has('messenger')],
        ];

        if ($this->has('messenger')) {
            $framework['messenger'] = [
                'transports' => ['async' => 'in-memory://'],
                'routing' => ['Phil\DonationsBundle\Application\Message\*' => 'async', SendDonationReceipt::class => 'async'],
            ];
        }

        if ($this->has('mailer')) {
            // Sent at once, so that a mail refused fails the message that asked for it.
            $framework['mailer'] = ['dsn' => 'null://null', 'message_bus' => false, 'headers' => ['From' => 'dons@example.org']];
        }

        if ($this->has('privacy')) {
            $framework += ['router' => ['utf8' => true], 'csrf_protection' => ['enabled' => true], 'lock' => 'flock'];
            $container->extension('phil_privacy', ['account_deletion' => ['export_directory' => $this->varDir().'/exports']]);
        }

        $container->extension('framework', $framework);
        $container->extension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:'], 'orm' => []]);

        if ($this->has('commerce')) {
            $container->extension('phil_commerce', ['offline_payments' => ['cheque'], 'refunds' => ['single_step' => true]]);
        }

        $container->extension('phil_donations', $this->donations + ['funds' => [
            'general' => ['title' => 'General fund', 'currency' => 'CAD', 'minimum' => '5', 'maximum' => '1000', 'tips' => [10]],
            'drive' => ['title' => 'Spring drive', 'currency' => 'CAD', 'minimum' => '5', 'maximum' => '1000', 'monthly' => false],
        ]]);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set('clock', MockClock::class)->args(['2026-12-02T10:00:00Z'])->public();
        $services->set(Donors::class)->public();
        $services->set(ReceiptTable::class)->args([service('doctrine.dbal.default_connection')])->public();
        $services->set(DonationReceipts::class)->args([service(ReceiptTable::class), service(ReceiptTable::class)]);
        $services->set(ReceiptPages::class)->args([service(TaxReceiptRecipients::class)->nullOnInvalid()]);
        $services->set(ReceiptPdf::class);
        $services->set(ReceiptEmails::class)
            ->args([service(ReceiptPages::class), service(ReceiptTable::class), service(ReceiptPages::class), service(ReceiptPages::class), 'dons@example.org'])
            ->arg('$donationPdf', service(ReceiptPdf::class));

        if ($this->has('mailer') && $this->has('messenger')) {
            $services->set(SendDonationReceiptHandler::class)
                ->args([service(ReceiptEmails::class), service('mailer.transports')])
                ->tag('messenger.message_handler', ['handles' => SendDonationReceipt::class]);
        }
    }

    private function has(string $part): bool
    {
        return match ($part) {
            'commerce' => isset($this->bundles['PhilCommerceBundle']),
            'privacy' => isset($this->bundles['PhilPrivacyBundle']),
            'translator' => 'bare' !== $this->environment,
            default => 'no_'.$part !== $this->environment,
        };
    }
}
