<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit;

use DateInterval;
use FilesystemIterator;
use Phil\ConversationBundle\Application\Conversations;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use Phil\InboundMailBundle\Application\Action;
use Phil\InboundMailBundle\Application\Contract\RawMessageSealerInterface;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\Authentication\PublicSuffixList;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\Outcome;
use Phil\InboundMailBundle\Domain\ReplyAddresses;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Console\FetchCommand;
use Phil\InboundMailBundle\Infrastructure\Console\IncinerateCommand;
use Phil\InboundMailBundle\Infrastructure\Console\ReceiveCommand;
use Phil\InboundMailBundle\Infrastructure\Console\ReplayCommand;
use Phil\InboundMailBundle\Infrastructure\Filesystem\FilesystemRawMessageStore;
use Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies;
use Phil\InboundMailBundle\Infrastructure\Imap\ImapMailbox;
use Phil\InboundMailBundle\Infrastructure\KeyManagement\KeyManagementSealer;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\InboundMailBundle\Infrastructure\Webhook\InboundMailConsumer;
use Phil\InboundMailBundle\Infrastructure\Webhook\MailgunRequestParser;
use Phil\InboundMailBundle\Infrastructure\Webhook\PostmarkRequestParser;
use Phil\InboundMailBundle\Infrastructure\Webhook\RawMimeRequestParser;
use Phil\InboundMailBundle\Infrastructure\Webhook\SesRequestParser;
use Phil\InboundMailBundle\PhilInboundMailBundle;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Mail;
use Phil\InboundMailBundle\Tests\Unit\Fixture\RecordingHandler;
use Phil\MimeReader\Limits;
use Phil\UploadScan\OnScanError;
use Phil\UploadScan\ScanPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\KeyLoader\InMemoryKeyLoader;
use Symfony\Component\KeyManagement\Local\SodiumKms;

#[CoversClass(PhilInboundMailBundle::class)]
final class PhilInboundMailBundleTest extends TestCase
{
    private const array BASE = ['store' => ['key' => 'inbound']];

    private const array IMAP = ['host' => 'h', 'user' => 'u', 'password' => 'p'];

    private ?string $directory = null;

    protected function tearDown(): void
    {
        if (null === $this->directory || !is_dir($this->directory)) {
            return;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $this->assertInstanceOf(SplFileInfo::class, $file);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->directory);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_inbound_mail', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_inbound_mail.enabled'));
        self::assertFalse($container->has(InboundMailReceiver::class));
        self::assertFalse($container->has(RawMessageStoreInterface::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([self::BASE]);

        self::assertTrue($container->getParameter('phil_inbound_mail.enabled'));
        self::assertEquals(new Definition(Limits::class, ['$maxBytes' => 26_214_400, '$maxDepth' => 12]), $container->getDefinition('phil_inbound_mail.reader')->getArgument(0));
        self::assertSame([[]], $container->getDefinition(Router::class)->getArguments());
        self::assertEquals([[], Action::Hold, Action::Hold, new Definition(ScanPolicy::class, [OnScanError::Reject]), null], $container->getDefinition(ScreeningPolicy::class)->getArguments());

        self::assertSame(FilesystemRawMessageStore::class, (string) $container->getAlias(RawMessageStoreInterface::class));
        self::assertEquals(['%kernel.project_dir%/var/inbound-mail', new Reference(RawMessageSealerInterface::class)], $container->getDefinition(FilesystemRawMessageStore::class)->getArguments());
        self::assertSame(KeyManagementSealer::class, (string) $container->getAlias(RawMessageSealerInterface::class));
        self::assertEquals([new Reference(DataKeyGeneratorInterface::class), 'inbound'], $container->getDefinition(KeyManagementSealer::class)->getArguments());

        $receiver = $container->getDefinition(InboundMailReceiver::class);
        self::assertTrue($receiver->isPublic());
        self::assertEquals(new ServiceLocatorArgument([]), $receiver->getArgument(4));
        self::assertSame(26_214_400, $receiver->getArgument(6));
        self::assertNull($receiver->getArgument(7));
        self::assertNull($receiver->getArgument(8));
        self::assertNull($receiver->getArgument(9));
        self::assertEquals(new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), $receiver->getArgument(10));
        self::assertSame(12, $receiver->getArgument(11));
        self::assertFalse($container->has(ReplyAddresses::class));
        self::assertFalse($container->has(ImapMailbox::class));
        self::assertFalse($container->has(FetchCommand::class));
        self::assertFalse($container->has(HelpdeskReplies::class));
        self::assertFalse($container->has(SesRequestParser::class));
        self::assertSame([['command' => 'phil:inbound-mail:replay']], $container->getDefinition(ReplayCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(InboundMailReceiver::class), new Reference(RawMessageStoreInterface::class), new Reference('phil_inbound_mail.clock')], $container->getDefinition(ReplayCommand::class)->getArguments());

        self::assertSame([['command' => 'phil:inbound-mail:receive']], $container->getDefinition(ReceiveCommand::class)->getTag('console.command'));
        self::assertSame(26_214_400, $container->getDefinition(ReceiveCommand::class)->getArgument(1));
        self::assertSame([['command' => 'phil:inbound-mail:incinerate']], $container->getDefinition(IncinerateCommand::class)->getTag('console.command'));
        self::assertEquals(new Definition(DateInterval::class, ['P30D']), $container->getDefinition(IncinerateCommand::class)->getArgument(2));

        self::assertEquals([new Reference(InboundMailReceiver::class), new Reference('phil_inbound_mail.clock'), 26_214_400, 300], $container->getDefinition(RawMimeRequestParser::class)->getArguments());
        self::assertEquals([new Reference(InboundMailReceiver::class)], $container->getDefinition(InboundMailConsumer::class)->getArguments());
        self::assertSame([['consumer' => 'phil_inbound_mail'], ['consumer' => 'phil_inbound_mail_postmark'], ['consumer' => 'phil_inbound_mail_mailgun_mime'], ['consumer' => 'phil_inbound_mail_ses']], $container->getDefinition(InboundMailConsumer::class)->getTag('remote_event.consumer'));
        self::assertEquals([new Reference(InboundMailReceiver::class), 26_214_400], $container->getDefinition(PostmarkRequestParser::class)->getArguments());
        self::assertEquals([new Reference(InboundMailReceiver::class), new Reference('phil_inbound_mail.clock'), 26_214_400, 300], $container->getDefinition(MailgunRequestParser::class)->getArguments());
    }

    public function testTheKeyOfTheSealIsRequired(): void
    {
        $this->expectExceptionObject(new InvalidConfigurationException('phil_inbound_mail.store.key names the master key of the KMS that seals the raw messages; set it, or set "encrypt" to false to keep them in clear.'));

        $this->load([]);
    }

    public function testAStoreInClearOrOnAnotherKms(): void
    {
        $container = $this->load([['store' => ['encrypt' => false, 'directory' => '/var/mail']]]);

        self::assertSame(['/var/mail', null], $container->getDefinition(FilesystemRawMessageStore::class)->getArguments());
        self::assertFalse($container->has(RawMessageSealerInterface::class));

        $container = $this->load([['store' => ['key' => 'k', 'kms' => 'key_management.vault']]]);
        self::assertEquals([new Reference('key_management.vault'), 'k'], $container->getDefinition(KeyManagementSealer::class)->getArguments());
    }

    public function testTheOtherStores(): void
    {
        $container = $this->load([['store' => ['type' => 'memory']]]);
        self::assertSame(InMemoryRawMessageStore::class, (string) $container->getAlias(RawMessageStoreInterface::class));
        self::assertTrue($container->hasDefinition(InMemoryRawMessageStore::class));
        self::assertFalse($container->has(FilesystemRawMessageStore::class));

        $container = $this->load([['store' => ['type' => 'service', 'service' => 'app.store']]]);
        self::assertSame('app.store', (string) $container->getAlias(RawMessageStoreInterface::class));
        self::assertFalse($container->has(InMemoryRawMessageStore::class));

        $this->expectExceptionObject(new InvalidConfigurationException('phil_inbound_mail.store.service names the store service when the type is "service".'));
        $this->load([['store' => ['type' => 'service']]]);
    }

    public function testEveryOption(): void
    {
        $container = $this->load([self::BASE + [
            'trusted_servers' => ['mx1.example.com', 'mx1.example.com', 'mx2.example.com'],
            'unauthenticated' => 'reject',
            'unknown_sender' => 'accept',
            'sender_directory' => 'app.directory',
            'scanner' => 'app.scanner',
            'on_scan_error' => 'accept_and_flag',
            'max_bytes' => 1024,
            'max_depth' => 4,
            'public_suffix_list' => '/etc/psl.dat',
            'reply_secret' => str_repeat('s', 32),
            'webhook' => ['tolerance' => 60],
            'routes' => [
                ['name' => 'support', 'address' => 'support@example.com', 'handler' => 'app.support'],
                ['name' => 'all', 'address' => '*@example.com', 'handler' => 'app.support'],
            ],
        ]]);

        self::assertEquals([['mx1.example.com', 'mx2.example.com'], Action::Reject, Action::Accept, new Definition(ScanPolicy::class, [OnScanError::AcceptAndFlag]), new Definition(PublicSuffixList::class, ['/etc/psl.dat'])->setFactory([PublicSuffixList::class, 'fromFile'])], $container->getDefinition(ScreeningPolicy::class)->getArguments());
        self::assertEquals([[new Definition(Route::class, ['support', 'support@example.com', 'app.support']), new Definition(Route::class, ['all', '*@example.com', 'app.support'])]], $container->getDefinition(Router::class)->getArguments());

        $receiver = $container->getDefinition(InboundMailReceiver::class);
        self::assertEquals(new ServiceLocatorArgument(['app.support' => new Reference('app.support')]), $receiver->getArgument(4));
        self::assertSame(1024, $receiver->getArgument(6));
        self::assertEquals(new Reference('app.scanner'), $receiver->getArgument(7));
        self::assertEquals(new Reference('app.directory'), $receiver->getArgument(8));
        self::assertEquals(new Reference(ReplyAddresses::class), $receiver->getArgument(9));
        self::assertSame([str_repeat('s', 32)], $container->getDefinition(ReplyAddresses::class)->getArguments());
        self::assertTrue($container->getDefinition(ReplyAddresses::class)->isPublic());
        self::assertSame(60, $container->getDefinition(RawMimeRequestParser::class)->getArgument(3));
        self::assertSame(1024, $container->getDefinition(RawMimeRequestParser::class)->getArgument(2));
        self::assertEquals(new Definition(Limits::class, ['$maxBytes' => 1024, '$maxDepth' => 4]), $container->getDefinition('phil_inbound_mail.reader')->getArgument(0));
        self::assertSame(4, $receiver->getArgument(11));
    }

    public function testTheMailboxTheHelpDeskAndSes(): void
    {
        $container = $this->load([self::BASE + [
            'imap' => ['host' => 'imap.example.com', 'user' => 'support', 'password' => 'secret', 'delete' => true, 'limit' => 10],
            'helpdesk' => ['requesters' => 'app.requesters', 'queue' => 'billing', 'subject_window' => 'P30D'],
            'webhook' => ['ses' => ['enabled' => true, 'http_client' => 'app.http']],
        ]]);

        $mailbox = $container->getDefinition(ImapMailbox::class);
        self::assertSame([ImapMailbox::class, 'overTls'], $mailbox->getFactory());
        self::assertSame(['imap.example.com', 993, 'support', 'secret', 'INBOX', true], $mailbox->getArguments());
        self::assertSame([['method' => 'reset']], $mailbox->getTag('kernel.reset'));
        self::assertEquals([new Reference(ImapMailbox::class), new Reference(InboundMailReceiver::class), 10], $container->getDefinition(FetchCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:inbound-mail:fetch']], $container->getDefinition(FetchCommand::class)->getTag('console.command'));

        self::assertEquals([
            new Reference(Helpdesk::class),
            new Reference(Conversations::class),
            new Reference('app.requesters'),
            new Definition(QueueName::class, ['billing'])->setFactory([QueueName::class, 'fromString']),
            new Reference('phil_inbound_mail.clock'),
            new Definition(DateInterval::class, ['P30D']),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(HelpdeskReplies::class)->getArguments());
        self::assertEquals([new Reference(InboundMailReceiver::class), new Reference('app.http')], $container->getDefinition(SesRequestParser::class)->getArguments());

        $container = $this->load([self::BASE + ['imap' => ['host' => 'h', 'user' => 'u', 'password' => 'p'], 'helpdesk' => ['requesters' => 'r', 'subject_window' => null]]]);
        self::assertSame(['h', 993, 'u', 'p', 'INBOX', false], $container->getDefinition(ImapMailbox::class)->getArguments());
        self::assertSame(50, $container->getDefinition(FetchCommand::class)->getArgument(2));
        self::assertNull($container->getDefinition(HelpdeskReplies::class)->getArgument(5));
        self::assertEquals(new Definition(QueueName::class, ['support'])->setFactory([QueueName::class, 'fromString']), $container->getDefinition(HelpdeskReplies::class)->getArgument(3));
        self::assertEquals(new Definition(DateInterval::class, ['P90D']), $this->load([self::BASE + ['helpdesk' => ['requesters' => 'r']]])->getDefinition(HelpdeskReplies::class)->getArgument(5));
    }

    public function testASubjectWindowIsADuration(): void
    {
        $this->expectExceptionObject(new InvalidConfigurationException('Invalid configuration for path "phil_inbound_mail.helpdesk.subject_window": The subject window is an ISO 8601 duration, such as "P90D"; "ninety days" is not.'));

        $this->load([self::BASE + ['helpdesk' => ['requesters' => 'r', 'subject_window' => 'ninety days']]]);
    }

    public function testWithoutTheWebhookComponent(): void
    {
        $container = new ContainerBuilder();
        $extension = new PhilInboundMailBundle(false)->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $extension->load([self::BASE], $container);

        self::assertFalse($container->has(RawMimeRequestParser::class));
        self::assertFalse($container->has(InboundMailConsumer::class));
        self::assertTrue($container->has(InboundMailReceiver::class));

        $container = new ContainerBuilder();
        $extension = new PhilInboundMailBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $extension->load([self::BASE], $container);
        self::assertTrue($container->has(RawMimeRequestParser::class), 'symfony/webhook is installed here');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'a route with a sub-address' => [['routes' => [['name' => 'a', 'address' => 'a+b@example.com', 'handler' => 'h']]], 'phil_inbound_mail.routes: The route "a" takes an address "local@domain" without sub-address, or "*@domain".'];
        yield 'two routes of a name' => [['routes' => [['name' => 'a', 'address' => 'a@example.com', 'handler' => 'h'], ['name' => 'a', 'address' => 'b@example.com', 'handler' => 'h']]], 'phil_inbound_mail.routes: Two routes are named "a".'];
        yield 'a retention under an hour' => [['store' => ['key' => 'k', 'retention' => 'PT59M']], 'The retention is an ISO 8601 duration of at least one hour, such as "P30D"; "PT59M" is not.'];
        yield 'a retention that is no duration' => [['store' => ['key' => 'k', 'retention' => 'thirty days']], 'The retention is an ISO 8601 duration of at least one hour, such as "P30D"; "thirty days" is not.'];
        yield 'a retention that is a number' => [['store' => ['key' => 'k', 'retention' => 30]], 'The retention is an ISO 8601 duration of at least one hour, such as "P30D"; 30 is not.'];
        yield 'accepting the unauthenticated' => [self::BASE + ['unauthenticated' => 'accept'], 'The value "accept" is not allowed for path "phil_inbound_mail.unauthenticated".'];
        yield 'a webhook tolerance too small' => [self::BASE + ['webhook' => ['tolerance' => 29]], 'The value 29 is too small for path "phil_inbound_mail.webhook.tolerance".'];
        yield 'a webhook tolerance too large' => [self::BASE + ['webhook' => ['tolerance' => 3601]], 'The value 3601 is too big for path "phil_inbound_mail.webhook.tolerance".'];
        yield 'a message limit too small' => [self::BASE + ['max_bytes' => 1023], 'The value 1023 is too small for path "phil_inbound_mail.max_bytes".'];
        yield 'a message limit too large' => [self::BASE + ['max_bytes' => 67_108_865], 'The value 67108865 is too big for path "phil_inbound_mail.max_bytes".'];
        yield 'a nesting too shallow' => [self::BASE + ['max_depth' => 1], 'The value 1 is too small for path "phil_inbound_mail.max_depth".'];
        yield 'a nesting too deep' => [self::BASE + ['max_depth' => 65], 'The value 65 is too big for path "phil_inbound_mail.max_depth".'];
        yield 'an IMAP port too small' => [self::BASE + ['imap' => self::IMAP + ['port' => 0]], 'The value 0 is too small for path "phil_inbound_mail.imap.port".'];
        yield 'an IMAP port too large' => [self::BASE + ['imap' => self::IMAP + ['port' => 65_536]], 'The value 65536 is too big for path "phil_inbound_mail.imap.port".'];
        yield 'an IMAP reading of no message' => [self::BASE + ['imap' => self::IMAP + ['limit' => 0]], 'The value 0 is too small for path "phil_inbound_mail.imap.limit".'];
        yield 'an IMAP reading too long' => [self::BASE + ['imap' => self::IMAP + ['limit' => FetchCommand::MAX_LIMIT + 1]], 'The value 1001 is too big for path "phil_inbound_mail.imap.limit".'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurations(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheDefaultsWrittenOut(): void
    {
        $container = $this->load([['unauthenticated' => 'hold', 'on_scan_error' => 'reject', 'store' => ['type' => 'filesystem', 'key' => 'inbound']]]);

        self::assertEquals([[], Action::Hold, Action::Hold, new Definition(ScanPolicy::class, [OnScanError::Reject]), null], $container->getDefinition(ScreeningPolicy::class)->getArguments());
        self::assertSame(FilesystemRawMessageStore::class, (string) $container->getAlias(RawMessageStoreInterface::class));
    }

    public function testTheLimitsOfTheOptions(): void
    {
        self::assertSame(30, $this->load([self::BASE + ['webhook' => ['tolerance' => 30]]])->getDefinition(RawMimeRequestParser::class)->getArgument(3));
        self::assertSame(3600, $this->load([self::BASE + ['webhook' => ['tolerance' => 3600]]])->getDefinition(RawMimeRequestParser::class)->getArgument(3));
        self::assertEquals(new Definition(DateInterval::class, ['PT1H']), $this->load([['store' => ['key' => 'k', 'retention' => 'PT1H']]])->getDefinition(IncinerateCommand::class)->getArgument(2));
        self::assertSame(67_108_864, $this->load([self::BASE + ['max_bytes' => 67_108_864]])->getDefinition(ReceiveCommand::class)->getArgument(1));
        self::assertSame(2, $this->load([self::BASE + ['max_depth' => 2]])->getDefinition(InboundMailReceiver::class)->getArgument(11));
        self::assertSame(64, $this->load([self::BASE + ['max_depth' => 64]])->getDefinition(InboundMailReceiver::class)->getArgument(11));
        self::assertSame(1, $this->load([self::BASE + ['imap' => self::IMAP + ['port' => 1, 'limit' => 1]]])->getDefinition(ImapMailbox::class)->getArgument(1));
        self::assertSame(1, $this->load([self::BASE + ['imap' => self::IMAP + ['limit' => 1]]])->getDefinition(FetchCommand::class)->getArgument(2));
        self::assertSame(65_535, $this->load([self::BASE + ['imap' => self::IMAP + ['port' => 65_535]]])->getDefinition(ImapMailbox::class)->getArgument(1));
        self::assertSame(FetchCommand::MAX_LIMIT, $this->load([self::BASE + ['imap' => self::IMAP + ['limit' => FetchCommand::MAX_LIMIT]]])->getDefinition(FetchCommand::class)->getArgument(2));
    }

    public function testTheCompiledContainerReceivesAMessage(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-inbound-mail-bundle-'.bin2hex(random_bytes(6));
        $handler = new RecordingHandler();
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $this->directory);
        $container->register(DataKeyGeneratorInterface::class, SodiumKms::class)->setArguments([new Definition(InMemoryKeyLoader::class, [['inbound' => str_repeat('k', 32)]])]);
        $container->register('app.support', RecordingHandler::class)->setSynthetic(true)->setPublic(true);
        $this->extension()->load([self::BASE + [
            'trusted_servers' => ['mx.example.com'],
            'routes' => [['name' => 'support', 'address' => 'support@example.com', 'handler' => 'app.support']],
        ]], $container);
        $container->compile(true);
        $container->set('app.support', $handler);

        $receiver = $container->get(InboundMailReceiver::class);
        $this->assertInstanceOf(InboundMailReceiver::class, $receiver);
        $receipt = $receiver->receive(Mail::raw(), ['support@example.com']);

        self::assertSame(Outcome::Delivered, $receipt->outcome);
        self::assertCount(1, $handler->deliveries);
        self::assertFileExists($this->directory.'/var/inbound-mail/'.substr($receipt->key, 0, 2).'/'.$receipt->key);
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilInboundMailBundle(true)->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
