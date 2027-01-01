<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit;

use ArrayObject;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\EmailAddress\EmailValidator;
use Phil\MailAuthCheck\Contract\TxtResolver;
use Phil\MailAuthCheck\Dns\StaticTxtResolver;
use Phil\MailAuthCheck\MailAuthCheck;
use Phil\Markup\Markup;
use Phil\NewsletterBundle\Application\ApprovalPolicy;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Contract\BounceMailbox;
use Phil\NewsletterBundle\Application\Contract\ConfirmationThrottle;
use Phil\NewsletterBundle\Application\Contract\SendThrottle;
use Phil\NewsletterBundle\Application\Handler\DeliverAudienceWebhookHandler;
use Phil\NewsletterBundle\Application\Handler\NewsletterSchedule;
use Phil\NewsletterBundle\Application\Handler\PurgeExpiredHandler;
use Phil\NewsletterBundle\Application\Handler\SendCampaignHandler;
use Phil\NewsletterBundle\Application\Handler\SendConfirmationHandler;
use Phil\NewsletterBundle\Application\Handler\SendDeliveryHandler;
use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Application\NewsletterKey;
use Phil\NewsletterBundle\Application\Retention;
use Phil\NewsletterBundle\Application\Sending\AuthenticationWarning;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Application\Sending\SendingCheck;
use Phil\NewsletterBundle\Application\Sending\StayMessage;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Application\SignedLinks;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Application\Tracking\ClickTracker;
use Phil\NewsletterBundle\Domain\Contract\ConsentRepository;
use Phil\NewsletterBundle\Domain\Contract\SuppressionRepository;
use Phil\NewsletterBundle\Domain\ValueObject\BreakerPolicy;
use Phil\NewsletterBundle\Infrastructure\Console\FetchBouncesCommand;
use Phil\NewsletterBundle\Infrastructure\Console\PurgeCommand;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchemaListener;
use Phil\NewsletterBundle\Infrastructure\DependencyInjection\NewsletterServices;
use Phil\NewsletterBundle\Infrastructure\Http\SubscriptionController;
use Phil\NewsletterBundle\Infrastructure\RateLimiter\SubscriptionRateLimiter;
use Phil\NewsletterBundle\Infrastructure\Webhook\AudienceWebhookListener;
use Phil\NewsletterBundle\PhilNewsletterBundle;
use Phil\NewsletterBundle\Tests\Unit\Fixture\DefinitionExporter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Snapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services the bundle registers, each with what it is given, written as text.
 */
#[CoversClass(NewsletterServices::class)]
#[CoversClass(PhilNewsletterBundle::class)]
final class NewsletterServicesTest extends TestCase
{
    private const array FULL = [
        'secret' => 'a-secret-of-sixteen-bytes',
        'connection' => 'doctrine.dbal.news_connection',
        'check_mail_domain' => false,
        'site' => 'main',
        'sites' => ['main' => ['base_url' => 'https://example.com'], 'shop' => ['base_url' => 'https://shop.example.com']],
        'default_profile' => '2024',
        'profiles' => [
            '2024' => ['from' => 'news@example.com', 'from_name' => 'News', 'identity' => ['name' => 'News Inc.', 'mailing_address' => '1 Main Street', 'contact' => '514 555-0100'], 'reply_to' => 'reply@example.com', 'transport' => 'bulk', 'unsubscribe_mailbox' => 'stop@example.com', 'window' => ['days' => [1, 2, 3], 'from' => '09:00', 'until' => '17:00', 'timezone' => 'America/Toronto'], 'daily_cap' => 1000, 'rate' => 30, 'domain_rates' => ['gmail.com' => 10], 'authentication' => ['dkim_selectors' => ['s1'], 'spf_includes' => ['_spf.example.net'], 'return_path' => 'rp.example.com']],
            'plain' => ['from' => 'plain@example.com'],
        ],
        'clicks' => ['minimum_seconds' => 4],
        'render_budget' => ['max_value_bytes' => 65_536, 'max_total_bytes' => 1_048_576, 'max_loop_items' => 500],
        'bounces' => [
            'soft_threshold' => 5,
            'verp' => ['enabled' => true, 'local_part' => 'rebonds', 'domain' => 'bounce.example.com', 'separator' => '-'],
            'imap' => ['enabled' => true, 'host' => 'imap.example.com', 'port' => 143, 'user' => 'bounces', 'password' => 'secret', 'folder' => 'Bounces', 'delete' => true],
            'remote_event_consumer' => 'provider',
        ],
        'rate_limiter_storage' => 'cache.news_limiter',
        'subscription' => ['rate_limit' => ['per_ip' => ['limit' => 20, 'interval' => '30 minutes'], 'per_address' => ['limit' => 2, 'interval' => '1 day'], 'resend_delay' => '15 minutes']],
        'webhooks' => ['crm' => ['url' => 'https://crm.example.com/hooks', 'events' => ['subscribed', 'unsubscribed']], 'all' => ['url' => 'https://all.example.com/hooks']],
        'preview_role' => 'ROLE_EDITOR',
        'approval' => ['required' => false, 'role' => 'ROLE_EDITOR_IN_CHIEF', 'four_eyes' => true],
        'circuit_breaker' => ['minimum' => 50, 'transport_failure_rate' => 20, 'bounce_rate' => 2.5, 'complaint_rate' => 0.1],
        'before_sending' => ['authentication' => false, 'complaint_rate' => 0.2, 'complaint_minimum' => 500, 'complaint_days' => 7],
    ];

    public function testTheDefaultServices(): void
    {
        $container = $this->load([]);

        Snapshot::assertSame('services-default', DefinitionExporter::export($container));
    }

    public function testTheServicesOfAFullConfiguration(): void
    {
        $container = $this->load(self::FULL, builder: $this->withDoctrine());

        Snapshot::assertSame('services-full', DefinitionExporter::export($container));
    }

    public function testTheBounceMailboxWithoutVerpIsAcceptedAndItsCommandWarns(): void
    {
        $container = $this->load(['bounces' => ['imap' => ['host' => 'imap.example.com', 'user' => 'u', 'password' => 'p']]]);

        self::assertFalse($container->getDefinition(FetchBouncesCommand::class)->getArgument(1));
    }

    public function testTheLimitsOfTheSubscriptionFormAreOnByDefaultAndTurnedOffExplicitly(): void
    {
        $container = $this->load([]);
        self::assertSame(SubscriptionRateLimiter::class, $container->getDefinition(NewsletterServices::SUBSCRIPTION_LIMITER)->getClass());
        self::assertSame(NewsletterServices::SUBSCRIPTION_LIMITER, (string) $container->getAlias(ConfirmationThrottle::class));
        self::assertSame(NewsletterServices::SUBSCRIPTION_LIMITER, (string) $container->getAlias(SubscriptionRateLimiter::class));
        self::assertSame(ConfirmationThrottle::class, $this->reference($container->getDefinition(Subscriptions::class)->getArgument(10)), 'An application may alias its own throttle.');
        self::assertSame(NewsletterServices::SUBSCRIPTION_LIMITER, $this->reference($container->getDefinition(SubscriptionController::class)->getArgument(11)));

        $off = $this->load(['subscription' => ['rate_limit' => false]]);
        self::assertFalse($off->hasDefinition(NewsletterServices::SUBSCRIPTION_LIMITER));
        self::assertFalse($off->hasAlias(ConfirmationThrottle::class));
        self::assertNull($off->getDefinition(Subscriptions::class)->getArgument(10));
        self::assertNull($off->getDefinition(SubscriptionController::class)->getArgument(11));
    }

    public function testTheCircuitBreakerIsOnByDefaultAndTurnedOffExplicitly(): void
    {
        $breaker = $this->load([])->getDefinition(SendRuns::class)->getArgument(5);
        self::assertInstanceOf(Definition::class, $breaker);
        self::assertSame([BreakerPolicy::class, [100, 10.0, 5.0, 0.3]], [$breaker->getClass(), $breaker->getArguments()]);
        self::assertNull($this->load(['circuit_breaker' => false])->getDefinition(SendRuns::class)->getArgument(5));
        self::assertSame([true, 'ROLE_NEWSLETTER_APPROVER', false], $this->load([])->getDefinition(ApprovalPolicy::class)->getArguments());
        self::assertTrue($this->load([])->getDefinition(SendCampaignHandler::class)->getArgument(6));
        self::assertFalse($this->load(['approval' => ['required' => false]])->getDefinition(SendCampaignHandler::class)->getArgument(6));
    }

    public function testTheCheckBeforeSendingIsOnByDefaultAndTurnedOffExplicitly(): void
    {
        self::assertSame(SendingCheck::class, $this->reference($this->load([])->getDefinition(SendRuns::class)->getArgument(6)));

        $off = $this->load(['before_sending' => false]);
        self::assertSame(SendingCheck::class, $this->reference($off->getDefinition(SendRuns::class)->getArgument(6)), 'The identity of the sender is still checked.');
        self::assertSame([null, null], [$off->getDefinition(SendingCheck::class)->getArgument(5), $off->getDefinition(SendingCheck::class)->getArgument(6)]);
        self::assertSame([false, false], [$off->hasDefinition(MailAuthCheck::class), $off->hasDefinition(TxtResolver::class)]);
    }

    public function testTheMessagesOutsideACampaignAreWarnedOfOnceADayUnlessTheDnsIsLeftOut(): void
    {
        $container = $this->load(['rate_limiter_storage' => 'cache.newsletter']);
        $warning = $container->getDefinition(AuthenticationWarning::class);
        $limiter = $warning->getArgument(1);
        self::assertInstanceOf(Definition::class, $limiter);
        $storage = $limiter->getArgument(1);
        self::assertInstanceOf(Definition::class, $storage);

        self::assertSame([MailAuthCheck::class, 'logger'], [$this->reference($warning->getArgument(0)), $this->reference($warning->getArgument(2))]);
        self::assertSame(['id' => 'phil_newsletter.authentication', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 day'], $limiter->getArgument(0));
        self::assertSame(['cache.newsletter', 'lock.factory'], [$this->reference($storage->getArgument(0)), $this->reference($limiter->getArgument(2))]);
        self::assertSame(AuthenticationWarning::class, $this->reference($container->getDefinition(SendDeliveryHandler::class)->getArgument(17)));
        self::assertSame(AuthenticationWarning::class, $this->reference($container->getDefinition(SendConfirmationHandler::class)->getArgument(14)));

        foreach ([false, ['authentication' => false]] as $off) {
            self::assertFalse($this->load(['before_sending' => $off])->hasDefinition(AuthenticationWarning::class));
        }
    }

    public function testTheResolverAndTheChecksOfTheApplicationAreKept(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(TxtResolver::class, StaticTxtResolver::class);
        $builder->register(MailAuthCheck::class, MailAuthCheck::class)->setArguments(['the-applications-own']);
        $container = $this->load([], $builder);

        self::assertSame(StaticTxtResolver::class, $container->getDefinition(TxtResolver::class)->getClass());
        self::assertSame(['the-applications-own'], $container->getDefinition(MailAuthCheck::class)->getArguments());
    }

    public function testADurationOfTheLimitsIsADuration(): void
    {
        foreach ([['per_ip' => ['interval' => 'soon']], ['per_address' => ['interval' => '0 seconds']], ['resend_delay' => '-5 minutes'], ['per_ip' => ['interval' => 'tomorrow']]] as $limits) {
            try {
                $this->load(['subscription' => ['rate_limit' => $limits]]);
                self::fail('A duration that is not one was accepted.');
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertMatchesRegularExpression('/^"subscription\.rate_limit\.(per_ip\.interval|per_address\.interval|resend_delay)" is a duration, such as "15 minutes", not "(soon|0 seconds|-5 minutes|tomorrow)"\.$/', $invalidConfigurationException->getMessage());
            }
        }

        self::assertTrue($this->load(['subscription' => ['rate_limit' => ['resend_delay' => '1 second']]])->hasDefinition(NewsletterServices::SUBSCRIPTION_LIMITER));
    }

    public function testTheKeysOfEachUseAreDerivedFromTheValueTheEnvironmentGivesAtRunTime(): void
    {
        $container = $this->load(['secret' => '%env(NEWSLETTER_TEST_SECRET)%'] + self::FULL);
        $runtime = new ContainerBuilder();
        $keys = [];

        foreach (['suppression' => $container->getDefinition(SuppressionRepository::class)->getArgument(2), 'verp' => $container->getDefinition(MessageComposer::class)->getArgument(1), 'bounces' => $container->getDefinition(BounceHandler::class)->getArgument(8)] as $name => $key) {
            self::assertInstanceOf(Definition::class, $key);
            self::assertSame([NewsletterKey::class, 'derive'], $key->getFactory());
            self::assertSame(['%env(NEWSLETTER_TEST_SECRET)%', 'bounces' === $name ? 'verp' : $name], $key->getArguments());
            $keys[$name] = $key;
        }

        $runtime->register('keys', ArrayObject::class)->setArguments([$keys])->setPublic(true);
        $_SERVER['NEWSLETTER_TEST_SECRET'] = str_repeat('s', 32);

        try {
            $runtime->compile(true);
            $derived = $runtime->get('keys');
            self::assertInstanceOf(ArrayObject::class, $derived);

            self::assertSame([
                'suppression' => hash_hmac('sha256', 'suppression', str_repeat('s', 32)),
                'verp' => hash_hmac('sha256', 'verp', str_repeat('s', 32)),
                'bounces' => hash_hmac('sha256', 'verp', str_repeat('s', 32)),
            ], $derived->getArrayCopy());
        } finally {
            unset($_SERVER['NEWSLETTER_TEST_SECRET']);
        }
    }

    public function testTheFormerSecretsReachWhatReadsThem(): void
    {
        $former = ['a-former-key-of-sixteen-bytes', 'an-older-key-of-sixteen-bytes'];
        $container = $this->load(['previous_secrets' => $former]);
        $arguments = static fn (ContainerBuilder $container, string $service, int|string $index): array => (array) $container->getDefinition($service)->getArgument($index);

        self::assertSame($former, $arguments($container, SignedLinks::class, 2));

        foreach ([[BounceHandler::class, 11], [SuppressionRepository::class, 3], [ConsentRepository::class, 2]] as [$service, $index]) {
            self::assertCount(2, $arguments($container, $service, $index));
            self::assertContainsOnlyInstancesOf(Definition::class, $arguments($container, $service, $index), 'Each key is derived for its use.');
        }

        $leaked = $this->load(['previous_secrets' => $former, 'previous_links' => false]);
        self::assertSame([], $arguments($leaked, SignedLinks::class, 2));
        self::assertSame([], $arguments($leaked, BounceHandler::class, 11));
        self::assertCount(2, $arguments($leaked, SuppressionRepository::class, 3));
        self::assertCount(2, $arguments($leaked, ConsentRepository::class, 2));
    }

    public function testWhatIsKeptForEverIsNotPurged(): void
    {
        $arguments = function (?string $unconfirmed, ?string $recipients, ?string $ended = null): array {
            $container = $this->load(['confirmation' => ['expire_after' => $unconfirmed], 'retention' => ['recipients' => $recipients, 'ended' => $ended]]);

            return [...\array_slice($container->getDefinition(Retention::class)->getArguments(), 4), $container->getDefinition(NewsletterSchedule::class)->getArgument(3)];
        };

        self::assertSame(['7 days', null, null, true], $arguments('7 days', null));
        self::assertSame([null, '1 day', null, true], $arguments(null, '1 day'));
        self::assertSame([null, null, '30 days', true], $arguments(null, null, '30 days'));
        self::assertSame([null, null, null, false], $arguments(null, null));
    }

    public function testTheInactiveSubscribersAreAskedToStayOnlyWhenItIsTurnedOn(): void
    {
        $nothingExpires = ['confirmation' => ['expire_after' => null], 'retention' => ['recipients' => null]];
        $off = $this->load($nothingExpires);

        self::assertFalse($off->hasDefinition(Inactivity::class));
        self::assertFalse($off->hasDefinition(StayMessage::class));
        self::assertNull($off->getDefinition(SendDeliveryHandler::class)->getArgument(18));
        self::assertNull($off->getDefinition(PurgeExpiredHandler::class)->getArgument(1));

        $on = $this->load([...$nothingExpires, 'inactivity' => ['ask_after' => '18 months']]);
        self::assertSame(['18 months', '30 days'], \array_slice($on->getDefinition(Inactivity::class)->getArguments(), 5));
        self::assertSame('30 days', $on->getDefinition(StayMessage::class)->getArgument(7));
        self::assertEquals(new Reference(StayMessage::class), $on->getDefinition(SendDeliveryHandler::class)->getArgument(18));
        self::assertEquals(new Reference(Inactivity::class), $on->getDefinition(PurgeExpiredHandler::class)->getArgument(1));
        self::assertEquals(new Reference(Inactivity::class), $on->getDefinition(PurgeCommand::class)->getArgument(1));
        self::assertTrue($on->getDefinition(NewsletterSchedule::class)->getArgument(3), 'The schedule asks, though nothing expires.');
    }

    #[TestWith(['ask_after'])]
    #[TestWith(['stop_after'])]
    public function testTheDelaysOfInactivityAreDurations(string $option): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"phil_newsletter.inactivity.%s" is a duration, such as "15 minutes", not "later".', $option));

        $this->load(['inactivity' => [$option => 'later']]);
    }

    public function testWhatIsKeptForATimeIsKeptForADuration(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_newsletter.retention.ended" is a duration, such as "15 minutes", not "later".');

        $this->load(['retention' => ['ended' => 'later']]);
    }

    public function testTheLinkOfAConfirmationMayLastLessThanItsSubscription(): void
    {
        $lifetime = fn (array $confirmation): mixed => $this->load(['confirmation' => $confirmation])->getDefinition(SendConfirmationHandler::class)->getArgument(15);

        self::assertSame(604_800, $lifetime([]));
        self::assertSame(259_200, $lifetime(['link_lifetime' => '3 days', 'expire_after' => '7 days']));
        self::assertSame(259_200, $lifetime(['link_lifetime' => '3 days', 'expire_after' => '3 days']));
        self::assertSame(5_184_000, $lifetime(['link_lifetime' => '60 days', 'expire_after' => null]));
    }

    /**
     * @param array<string, string> $confirmation
     */
    #[TestWith([['expire_after' => '6 days'], '"phil_newsletter.confirmation.expire_after" is no shorter than "phil_newsletter.confirmation.link_lifetime", "7 days", not "6 days".'])]
    #[TestWith([['link_lifetime' => '31 days'], '"phil_newsletter.confirmation.expire_after" is no shorter than "phil_newsletter.confirmation.link_lifetime", "31 days", not "30 days".'])]
    #[TestWith([['expire_after' => 'later'], '"phil_newsletter.confirmation.expire_after" is a duration, such as "15 minutes", not "later".'])]
    #[TestWith([['link_lifetime' => 'soon'], '"phil_newsletter.confirmation.link_lifetime" is a duration, such as "15 minutes", not "soon".'])]
    public function testAnUnconfirmedSubscriptionIsKeptWhileItsLinkWorks(array $confirmation, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load(['confirmation' => $confirmation]);
    }

    public function testTheSchemaListenerNeedsDoctrineBundle(): void
    {
        self::assertFalse($this->load([])->hasDefinition(NewsletterSchemaListener::class));
        self::assertTrue($this->load([], builder: $this->withDoctrine())->hasDefinition(NewsletterSchemaListener::class));
    }

    public function testTheValidatorAndTheMarkupOfTheApplicationAreKept(): void
    {
        $builder = new ContainerBuilder();
        $builder->setDefinition(Markup::class, new Definition('stdClass'));
        $builder->setDefinition(EmailValidator::class, new Definition('stdClass'));

        $container = $this->load([], $builder);

        self::assertSame('stdClass', $container->getDefinition(Markup::class)->getClass());
        self::assertSame('stdClass', $container->getDefinition(EmailValidator::class)->getClass());
        self::assertSame([], $container->getDefinition(EmailValidator::class)->getArguments());
    }

    public function testAConfigurationOfTheWrongTypesIsReadAsEmptyValues(): void
    {
        $config = [
            ...$this->processed(self::FULL),
            'clicks' => ['minimum_seconds' => 'x'],
            'bounces' => [
                'soft_threshold' => 'x',
                'verp' => ['enabled' => true, 'local_part' => 'rebonds', 'domain' => 'bounce.example.com', 'separator' => '-'],
                'imap' => ['enabled' => true, 'host' => 5, 'port' => 'x', 'user' => 'bounces', 'password' => 'secret', 'folder' => 'Bounces', 'delete' => true],
                'remote_event_consumers' => ['provider'],
            ],
            'webhooks' => ['crm' => ['url' => 'https://crm.example.com/hooks', 'events' => ['first' => 'subscribed', 'second' => 4]], 'odd' => ['url' => 5, 'events' => 'x']],
        ];

        $container = $this->load($config, null, false);

        self::assertSame(0, $container->getDefinition(ClickTracker::class)->getArgument(6));
        self::assertSame(0, $container->getDefinition(BounceHandler::class)->getArgument(9));
        $imap = $container->getDefinition(BounceMailbox::class)->getArguments();
        self::assertSame(['', 0], [$imap[0], $imap[1]]);
        $listener = $container->getDefinition(AudienceWebhookListener::class)->getArgument(1);
        self::assertSame(['crm' => ['subscribed', ''], 'odd' => []], $listener);
        self::assertSame(['crm' => 'https://crm.example.com/hooks', 'odd' => ''], $container->getDefinition(DeliverAudienceWebhookHandler::class)->getArgument(2));
        self::assertTrue($container->hasDefinition(SendThrottle::class));
    }

    public function testTheMessagesOfARecipientAreKeptForADuration(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_newsletter.retention.recipients" is a duration, such as "15 minutes", not "a while".');

        $this->load(['retention' => ['recipients' => 'a while']]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private function load(array $config, ?ContainerBuilder $builder = null, bool $processed = true): ContainerBuilder
    {
        $builder ??= new ContainerBuilder();
        $builder->setParameter('kernel.secret', 'a-secret-of-sixteen-bytes');

        $bundle = new PhilNewsletterBundle();

        if ($processed) {
            $extension = $bundle->getContainerExtension();
            self::assertNotNull($extension);
            $extension->load([$config], $builder);

            return $builder;
        }

        $instanceof = [];
        $bundle->loadExtension($config, new ContainerConfigurator($builder, new PhpFileLoader($builder, new FileLocator()), $instanceof, __FILE__, __FILE__), $builder);

        return $builder;
    }

    /**
     * As the kernel loads an extension: it names the bundles, and no other extension is registered.
     */
    private function withDoctrine(): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.bundles', ['DoctrineBundle' => DoctrineBundle::class]);

        return $builder;
    }

    /**
     * @param array<array-key, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function processed(array $config): array
    {
        $extension = new PhilNewsletterBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);

        return new Processor()->processConfiguration($configuration, [$config]);
    }

    private function reference(mixed $argument): string
    {
        self::assertInstanceOf(Reference::class, $argument);

        return (string) $argument;
    }
}
