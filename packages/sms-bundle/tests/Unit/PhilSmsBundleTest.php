<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\Phone\PhoneNumber;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\Contract\SubjectPhones;
use Phil\SmsBundle\Application\SmsReceiver;
use Phil\SmsBundle\Application\SmsSender;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;
use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Domain\Keyword;
use Phil\SmsBundle\Infrastructure\Doctrine\ConsentSchemaListener;
use Phil\SmsBundle\Infrastructure\Doctrine\DbalConsentStore;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Infrastructure\Privacy\SmsPrivacy;
use Phil\SmsBundle\Infrastructure\Privacy\SubjectIsPhone;
use Phil\SmsBundle\Infrastructure\RemoteEvent\SmsEventConsumer;
use Phil\SmsBundle\PhilSmsBundle;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\SmsBundle\Tests\Unit\Fixture\RecordingTexter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Notifier\TexterInterface;
use Symfony\Component\RemoteEvent\Event\Sms\SmsEvent;

#[CoversClass(PhilSmsBundle::class)]
final class PhilSmsBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_sms.enabled'));
        self::assertTrue($container->hasDefinition(SmsSender::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_sms.enabled'));
        self::assertFalse($container->hasDefinition(SmsSender::class));
        self::assertFalse($container->hasAlias(ConsentStoreInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_sms', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(InMemoryConsentStore::class, (string) $container->getAlias(ConsentStoreInterface::class));
        self::assertTrue($container->getAlias(ConsentStoreInterface::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryConsentStore::class)->getTag('kernel.reset'));
        self::assertSame([true, 10, null], \array_slice($container->getDefinition(SmsSender::class)->getArguments(), 3));
        self::assertSame([['stop' => null, 'start' => null, 'help' => null], null], \array_slice($container->getDefinition(SmsReceiver::class)->getArguments(), 3));
        self::assertSame([], $container->findTaggedServiceIds('remote_event.consumer'));
    }

    public function testTheServicesWork(): void
    {
        $container = $this->load([[
            'from' => '+15145550100',
            'require_mobile' => false,
            'max_segments' => 2,
            'default_region' => 'CA',
            'replies' => ['stop' => 'Bye.'],
            'remote_event_consumers' => ['provider'],
        ]]);
        $texter = new RecordingTexter();
        $events = new RecordingDispatcher();
        $container->set(TexterInterface::class, $texter);
        $container->register('event_dispatcher')->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events);

        $sender = $container->get(SmsSender::class);
        self::assertInstanceOf(SmsSender::class, $sender);
        $sender->send(PhoneNumber::parse('+33123456789'), 'Hello');
        self::assertSame('+15145550100', $texter->sent[0]->getFrom());

        $receiver = $container->get(SmsReceiver::class);
        self::assertInstanceOf(SmsReceiver::class, $receiver);
        self::assertSame(Keyword::Stop, $receiver->receive(new InboundSms(PhoneNumber::parse('+33612345678'), 'STOP', new DateTimeImmutable())));
        self::assertSame('Bye.', $texter->sent[1]->getSubject());
        self::assertCount(3, $events->events);

        $consents = $container->get(Consents::class);
        self::assertInstanceOf(Consents::class, $consents);
        self::assertTrue($consents->isOptedOut(PhoneNumber::parse('+33612345678')));
    }

    /**
     * @param array<string, string> $config
     */
    #[TestWith([[], null])]
    #[TestWith([['default_region' => 'CA'], 'CA'])]
    public function testTheDefaultRegionIsAParameterOtherPackagesRead(array $config, ?string $region): void
    {
        $container = $this->load([$config]);

        self::assertTrue($container->hasParameter('phil_sms.default_region'));
        self::assertSame($region, $container->getParameter('phil_sms.default_region'));
    }

    public function testTheConsentsArePartOfTheAccessAndErasureRequests(): void
    {
        $container = $this->load([]);
        $container->set(TexterInterface::class, new RecordingTexter());

        self::assertSame([SmsPrivacy::class => [[]]], $container->findTaggedServiceIds('phil_privacy.exporter'));
        self::assertSame([SmsPrivacy::class => [[]]], $container->findTaggedServiceIds('phil_privacy.eraser'));
        self::assertSame(SubjectIsPhone::class, (string) $container->getAlias(SubjectPhones::class));

        $container->getDefinition(SmsPrivacy::class)->setPublic(true);
        $container->compile(true);

        $consents = $container->get(Consents::class);
        self::assertInstanceOf(Consents::class, $consents);
        $consents->optIn(PhoneNumber::parse('+33612345678'), ConsentSource::Application, 'Form');

        $privacy = $container->get(SmsPrivacy::class);
        self::assertInstanceOf(SmsPrivacy::class, $privacy);
        $privacy->erase(DataSubject::fromString('+33612345678'));
        self::assertTrue($consents->isOptedOut(PhoneNumber::parse('+33612345678')));
    }

    public function testTheRemoteEventConsumers(): void
    {
        $container = $this->load([['default_region' => 'CA', 'remote_event_consumers' => ['twilio', 'vonage']]]);

        self::assertSame(
            ['phil_sms.remote_event_consumer.twilio' => [['consumer' => 'twilio']], 'phil_sms.remote_event_consumer.vonage' => [['consumer' => 'vonage']]],
            $container->findTaggedServiceIds('remote_event.consumer'),
        );

        $definition = $container->getDefinition('phil_sms.remote_event_consumer.twilio');
        self::assertSame(SmsEventConsumer::class, $definition->getClass());
        self::assertSame('CA', $definition->getArgument(2));

        $container->set(TexterInterface::class, new RecordingTexter());
        $container->getDefinition('phil_sms.remote_event_consumer.vonage')->setPublic(true);
        $container->compile(true);

        $consumer = $container->get('phil_sms.remote_event_consumer.vonage');
        self::assertInstanceOf(SmsEventConsumer::class, $consumer);
        $event = new SmsEvent(SmsEvent::UNSUBSCRIBED, 'EV1', []);
        $event->setRecipientPhone('514 555-0100');

        $consumer->consume($event);

        $consents = $container->get(Consents::class);
        self::assertInstanceOf(Consents::class, $consents);
        self::assertTrue($consents->isOptedOut(PhoneNumber::parse('+15145550100')));
    }

    public function testTheApplicationsConsentStore(): void
    {
        $container = $this->load([['consent_store' => 'app.consent_store']]);

        self::assertSame('app.consent_store', (string) $container->getAlias(ConsentStoreInterface::class));
        self::assertTrue($container->getAlias(ConsentStoreInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(InMemoryConsentStore::class));
    }

    public function testTheConsentsInATableOfAConnection(): void
    {
        $container = $this->load([['consent_connection' => 'audit']]);

        self::assertSame(DbalConsentStore::class, (string) $container->getAlias(ConsentStoreInterface::class));
        self::assertTrue($container->getAlias(ConsentStoreInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.audit_connection')], $container->getDefinition(DbalConsentStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.audit_connection')], $container->getDefinition(ConsentSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'audit']], $container->getDefinition(ConsentSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition(InMemoryConsentStore::class));
    }

    public function testAStoreAndAConnectionTogetherAreRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/The consents are kept by a service or in a table of a connection, not both: .+ given\./');

        $this->load([['consent_store' => 'app.consent_store', 'consent_connection' => 'default']]);
    }

    public function testTheRecordsInMemoryAreRefusedInProduction(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIs(PhilSmsBundle::MEMORY_STORE_IN_PROD);

        $this->load([], 'prod');
    }

    /**
     * @param array<string, string> $config
     */
    #[TestWith([['consent_connection' => 'default'], DbalConsentStore::class])]
    #[TestWith([['consent_store' => 'app.consent_store'], 'app.consent_store'])]
    public function testAStoreThatOutlivesTheProcessIsAcceptedInProduction(array $config, string $store): void
    {
        self::assertSame($store, (string) $this->load([$config], 'prod')->getAlias(ConsentStoreInterface::class));
    }

    public function testTheRecordsInMemoryAreAcceptedOutsideProduction(): void
    {
        self::assertSame(InMemoryConsentStore::class, (string) $this->load([], 'dev')->getAlias(ConsentStoreInterface::class));
    }

    #[TestWith(['ca'])]
    #[TestWith(['CAN'])]
    #[TestWith(['C'])]
    #[TestWith([' CA'])]
    #[TestWith([12])]
    public function testABadDefaultRegionIsRefused(mixed $region): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/The default region is an ISO 3166-1 alpha-2 code in capitals, .+ given\./');

        $this->load([['default_region' => $region]]);
    }

    #[TestWith([0])]
    #[TestWith([256])]
    public function testMaxSegmentsIsBounded(int $segments): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['max_segments' => $segments]]);
    }

    public function testMaxSegmentsBounds(): void
    {
        self::assertSame(1, $this->load([['max_segments' => 1]])->getDefinition(SmsSender::class)->getArgument(4));
        self::assertSame(255, $this->load([['max_segments' => 255]])->getDefinition(SmsSender::class)->getArgument(4));
    }

    public function testAnEmptyConsumerNameIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['remote_event_consumers' => ['']]]);
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs, ?string $environment = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $environment) {
            $container->setParameter('kernel.environment', $environment);
        }

        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilSmsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
