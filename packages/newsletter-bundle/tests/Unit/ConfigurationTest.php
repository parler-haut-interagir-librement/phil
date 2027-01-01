<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit;

use Phil\NewsletterBundle\PhilNewsletterBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;

#[CoversClass(PhilNewsletterBundle::class)]
final class ConfigurationTest extends TestCase
{
    public function testTheDefaults(): void
    {
        self::assertSame([
            'enabled' => true,
            'secret' => '%kernel.secret%',
            'previous_secrets' => [],
            'previous_links' => true,
            'connection' => 'doctrine.dbal.default_connection',
            'check_mail_domain' => true,
            'site' => 'default',
            'sites' => [],
            'default_profile' => 'default',
            'profiles' => [],
            'clicks' => ['minimum_seconds' => 10],
            'bounces' => [
                'soft_threshold' => 3,
                'verp' => ['enabled' => false, 'local_part' => 'bounces', 'domain' => 'example.com', 'separator' => '+'],
                'imap' => ['enabled' => false, 'host' => '', 'port' => 993, 'user' => '', 'password' => '', 'folder' => 'INBOX', 'delete' => false],
                'remote_event_consumers' => [],
            ],
            'rate_limiter_storage' => 'cache.rate_limiter',
            'subscription' => ['rate_limit' => ['enabled' => true, 'per_ip' => ['limit' => 10, 'interval' => '1 hour'], 'per_address' => ['limit' => 5, 'interval' => '1 hour'], 'resend_delay' => '5 minutes']],
            'confirmation' => ['link_lifetime' => '7 days', 'expire_after' => '30 days'],
            'retention' => ['recipients' => '13 months', 'ended' => null],
            'inactivity' => ['enabled' => false, 'ask_after' => '12 months', 'stop_after' => '30 days'],
            'consent' => ['form_version' => '1', 'proof_years' => 3],
            'webhooks' => [],
            'render_budget' => ['max_value_bytes' => 1_048_576, 'max_total_bytes' => 16_777_216, 'max_loop_items' => 10_000],
            'preview_role' => 'ROLE_ADMIN',
            'approval' => ['required' => true, 'role' => 'ROLE_NEWSLETTER_APPROVER', 'four_eyes' => false],
            'circuit_breaker' => ['enabled' => true, 'minimum' => 100, 'transport_failure_rate' => 10.0, 'bounce_rate' => 5.0, 'complaint_rate' => 0.3],
            'before_sending' => ['enabled' => true, 'authentication' => true, 'complaint_rate' => 0.3, 'complaint_minimum' => 100, 'complaint_days' => 30],
        ], $this->process([]));
    }

    public function testTheCheckBeforeSendingIsTurnedOffExplicitlyAndItsValuesAreBounded(): void
    {
        self::assertSame(['enabled' => false, 'authentication' => true, 'complaint_rate' => 0.3, 'complaint_minimum' => 100, 'complaint_days' => 30], $this->process(['before_sending' => false])['before_sending']);
        $lowest = ['authentication' => false, 'complaint_rate' => 0.0, 'complaint_minimum' => 1, 'complaint_days' => 1];
        self::assertSame($lowest + ['enabled' => true], $this->process(['before_sending' => $lowest])['before_sending']);

        foreach (['complaint_rate' => [-0.1, 100.1], 'complaint_minimum' => [0], 'complaint_days' => [0]] as $option => $values) {
            foreach ($values as $value) {
                try {
                    $this->process(['before_sending' => [$option => $value]]);
                    self::fail('An invalid limit was accepted.');
                } catch (InvalidConfigurationException $invalidConfigurationException) {
                    self::assertStringContainsString('before_sending.'.$option, $invalidConfigurationException->getMessage());
                }
            }
        }

        self::assertSame(['complaint_rate' => 100.0, 'enabled' => true, 'authentication' => true, 'complaint_minimum' => 100, 'complaint_days' => 30], $this->process(['before_sending' => ['complaint_rate' => 100.0]])['before_sending']);

        foreach (['dkim_selectors', 'spf_includes'] as $names) {
            try {
                $this->process(['profiles' => ['news' => ['from' => 'news@example.com', 'authentication' => [$names => ['']]]]]);
                self::fail('An empty name was accepted.');
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString($names, $invalidConfigurationException->getMessage());
            }
        }
    }

    public function testTheCircuitBreakerIsTurnedOffExplicitlyAndItsRatesArePercentages(): void
    {
        self::assertSame(['enabled' => false, 'minimum' => 100, 'transport_failure_rate' => 10.0, 'bounce_rate' => 5.0, 'complaint_rate' => 0.3], $this->process(['circuit_breaker' => false])['circuit_breaker']);

        foreach ([['minimum' => 0], ['bounce_rate' => -0.1], ['complaint_rate' => 100.1], ['transport_failure_rate' => 101]] as $invalid) {
            try {
                $this->process(['circuit_breaker' => $invalid]);
                self::fail('An invalid threshold was accepted.');
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString('circuit_breaker', $invalidConfigurationException->getMessage());
            }
        }

        try {
            $this->process(['approval' => ['role' => '']]);
            self::fail('An empty role was accepted.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertStringContainsString('approval.role', $invalidConfigurationException->getMessage());
        }
    }

    public function testEachBudgetOfARenderIsOneAtLeast(): void
    {
        self::assertSame(['max_value_bytes' => 1, 'max_total_bytes' => 1, 'max_loop_items' => 1], $this->process(['render_budget' => ['max_value_bytes' => 1, 'max_total_bytes' => 1, 'max_loop_items' => 1]])['render_budget']);

        foreach (['max_value_bytes', 'max_total_bytes', 'max_loop_items'] as $budget) {
            try {
                $this->process(['render_budget' => [$budget => 0]]);
                self::fail('A budget of zero was accepted.');
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString('render_budget.'.$budget, $invalidConfigurationException->getMessage());
            }
        }
    }

    public function testTheProofOfAConsentIsKeptThreeToTenYears(): void
    {
        self::assertSame(['form_version' => '2026-12', 'proof_years' => 10], $this->process(['consent' => ['form_version' => '2026-12', 'proof_years' => 10]])['consent']);
        self::assertSame(['form_version' => str_repeat('é', 64), 'proof_years' => 3], $this->process(['consent' => ['form_version' => str_repeat('é', 64)]])['consent']);

        foreach ([['proof_years' => 2], ['proof_years' => 11], ['form_version' => ''], ['form_version' => str_repeat('v', 65)]] as $refused) {
            try {
                $this->process(['consent' => $refused]);
                self::fail('Accepted: '.json_encode($refused));
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString('phil_newsletter.consent.'.array_key_first($refused), $invalidConfigurationException->getMessage());
            }
        }
    }

    public function testSevenFormerSecretsAreAcceptedAtMost(): void
    {
        $former = array_fill(0, 7, 'a-former-key-of-sixteen-bytes');
        self::assertSame($former, $this->process(['previous_secrets' => $former])['previous_secrets']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('At most 7 previous secrets are accepted: drop the oldest.');

        $this->process(['previous_secrets' => [...$former, 'one-more-key-of-sixteen-bytes']]);
    }

    public function testTheIdentityOfAProfileIsWhole(): void
    {
        $identity = ['name' => 'News Inc.', 'mailing_address' => '1 Main Street', 'contact' => 'news@example.com'];
        $profiles = $this->process(['profiles' => ['news' => ['from' => 'news@example.com', 'identity' => $identity]]])['profiles'];
        self::assertIsArray($profiles);
        self::assertIsArray($profiles['news']);
        self::assertSame($identity, $profiles['news']['identity']);

        foreach (array_keys($identity) as $part) {
            foreach ([array_diff_key($identity, [$part => true]), [$part => ''] + $identity] as $refused) {
                try {
                    $this->process(['profiles' => ['news' => ['from' => 'news@example.com', 'identity' => $refused]]]);
                    self::fail('An identity without its '.$part.' was accepted.');
                } catch (InvalidConfigurationException $invalidConfigurationException) {
                    self::assertStringContainsString($part, $invalidConfigurationException->getMessage());
                }
            }
        }
    }

    public function testTheLowestValuesOfTheCircuitBreakerAreAccepted(): void
    {
        $breaker = $this->process(['circuit_breaker' => ['minimum' => 1, 'transport_failure_rate' => 0.0, 'bounce_rate' => 0.0, 'complaint_rate' => 0.0]])['circuit_breaker'];

        self::assertSame(['minimum' => 1, 'transport_failure_rate' => 0.0, 'bounce_rate' => 0.0, 'complaint_rate' => 0.0, 'enabled' => true], $breaker);
    }

    public function testTheDefaultsOfAProfile(): void
    {
        $profiles = $this->process(['profiles' => ['news' => ['from' => 'news@example.com']]])['profiles'];
        self::assertIsArray($profiles);

        self::assertSame([
            'from' => 'news@example.com',
            'from_name' => '',
            'reply_to' => null,
            'transport' => null,
            'unsubscribe_mailbox' => null,
            'window' => ['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '00:00', 'until' => '24:00', 'timezone' => 'UTC'],
            'daily_cap' => null,
            'rate' => 120,
            'domain_rates' => [],
            'authentication' => ['dkim_selectors' => [], 'spf_includes' => [], 'return_path' => null],
        ], $profiles['news'] ?? null);
    }

    public function testTheLimitsOfTheSubscriptionFormAreTurnedOffExplicitly(): void
    {
        self::assertFalse($this->limitsOf($this->process(['subscription' => ['rate_limit' => false]]))['enabled']);
        self::assertEquals(['enabled' => true, 'per_ip' => ['limit' => 3, 'interval' => '10 minutes'], 'per_address' => ['limit' => 5, 'interval' => '1 hour'], 'resend_delay' => '1 hour'], $this->limitsOf($this->process(['subscription' => ['rate_limit' => ['per_ip' => ['limit' => 3, 'interval' => '10 minutes'], 'resend_delay' => '1 hour']]])));

        foreach ([['per_ip' => ['interval' => '']], ['resend_delay' => '']] as $empty) {
            try {
                $this->process(['subscription' => ['rate_limit' => $empty]]);
                self::fail('An empty duration was accepted.');
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString('cannot contain an empty value', $invalidConfigurationException->getMessage());
            }
        }
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function limitsOf(array $config): array
    {
        $subscription = $config['subscription'] ?? null;
        self::assertIsArray($subscription);
        self::assertIsArray($subscription['rate_limit'] ?? null);

        return $subscription['rate_limit'];
    }

    /**
     * @param array<array-key, mixed> $config
     * @param array<array-key, mixed> $below
     */
    #[DataProvider('limits')]
    public function testEachNumberAcceptsItsMinimumAndRefusesWhatIsBelow(array $config, array $below): void
    {
        $this->process($config);

        $this->expectException(InvalidConfigurationException::class);
        $this->process($below);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<array-key, mixed>}>
     */
    public static function limits(): iterable
    {
        yield 'a daily ceiling' => [['profiles' => ['n' => ['from' => 'a@example.com', 'daily_cap' => 1]]], ['profiles' => ['n' => ['from' => 'a@example.com', 'daily_cap' => 0]]]];
        yield 'a pace' => [['profiles' => ['n' => ['from' => 'a@example.com', 'rate' => 1]]], ['profiles' => ['n' => ['from' => 'a@example.com', 'rate' => 0]]]];
        yield 'a pace of one domain' => [['profiles' => ['n' => ['from' => 'a@example.com', 'domain_rates' => ['gmail.com' => 1]]]], ['profiles' => ['n' => ['from' => 'a@example.com', 'domain_rates' => ['gmail.com' => 0]]]]];
        yield 'the seconds of a click' => [['clicks' => ['minimum_seconds' => 0]], ['clicks' => ['minimum_seconds' => -1]]];
        yield 'the subscriptions of a client' => [['subscription' => ['rate_limit' => ['per_ip' => ['limit' => 1]]]], ['subscription' => ['rate_limit' => ['per_ip' => ['limit' => 0]]]]];
        yield 'the subscriptions of an address' => [['subscription' => ['rate_limit' => ['per_address' => ['limit' => 1]]]], ['subscription' => ['rate_limit' => ['per_address' => ['limit' => 0]]]]];
        yield 'the soft bounces' => [['bounces' => ['soft_threshold' => 1]], ['bounces' => ['soft_threshold' => 0]]];
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function process(array $config): array
    {
        $extension = new PhilNewsletterBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);

        return new Processor()->processConfiguration($configuration, [$config]);
    }
}
