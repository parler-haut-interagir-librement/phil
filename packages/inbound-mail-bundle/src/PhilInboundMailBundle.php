<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle;

use DateInterval;
use DateTimeImmutable;
use Exception;
use Override;
use Phil\ConversationBundle\Application\Conversations;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use Phil\InboundMailBundle\Application\Action;
use Phil\InboundMailBundle\Application\Contract\RawMessageSealerInterface;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\Authentication\PublicSuffixList;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\Exception\InvalidRoute;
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
use Phil\MimeReader\Limits;
use Phil\MimeReader\MimeReader;
use Phil\UploadScan\OnScanError;
use Phil\UploadScan\ScanPolicy;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\Webhook\Client\AbstractRequestParser;

/**
 * Inbound email in a Symfony application, on `phil/mime-reader`: raw messages received from a mail server's pipe or a
 * relay's webhook, kept sealed under their key and incinerated after the retention, routed by address or sub-address to
 * the application's handlers, screened by the trusted `Authentication-Results`, the sender directory, signed reply
 * addresses and `phil/upload-scan`, then delivered or held for moderation.
 *
 * ```yaml
 * phil_inbound_mail:
 *     trusted_servers: ['mx.example.org']
 *     store:
 *         key: inbound-mail
 *     routes:
 *         - { name: support, address: 'support@example.org', handler: App\Mail\SupportHandler }
 * ```
 */
final class PhilInboundMailBundle extends AbstractBundle
{
    public const int DEFAULT_MAX_BYTES = 26_214_400;

    public const int DEFAULT_MAX_DEPTH = 12;

    /**
     * The names of the remote events' consumer, which the Webhook component's routing gives each parser too: a relay's
     * raw message, Postmark's, Mailgun's — whose URL ends in `mime`, so that Mailgun posts the raw message — and SES's.
     */
    public const string WEBHOOK = 'phil_inbound_mail';

    public const string WEBHOOK_POSTMARK = 'phil_inbound_mail_postmark';

    public const string WEBHOOK_MAILGUN = 'phil_inbound_mail_mailgun_mime';

    public const string WEBHOOK_SES = 'phil_inbound_mail_ses';

    #[Override]
    protected string $extensionAlias = 'phil_inbound_mail';

    /**
     * @param bool|null $webhook whether symfony/webhook is installed; null to look
     */
    public function __construct(
        private readonly ?bool $webhook = null,
    ) {
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->arrayNode('trusted_servers')
                    ->info('The authentication service identifiers of the receiving servers whose Authentication-Results are read; they must remove the fields that claim their identifier from incoming messages.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue([])
                ->end()
                ->enumNode('unauthenticated')
                    ->info('What becomes of a message no trusted result authenticates: held for a moderator, or rejected. A DMARC failure is always rejected.')
                    ->values([Action::Hold->value, Action::Reject->value])
                    ->defaultValue(Action::Hold->value)
                ->end()
                ->enumNode('unknown_sender')
                    ->info('What becomes of an authenticated author the sender directory does not know.')
                    ->values([Action::Accept->value, Action::Hold->value, Action::Reject->value])
                    ->defaultValue(Action::Hold->value)
                ->end()
                ->scalarNode('sender_directory')
                    ->info('The service of a Phil\InboundMailBundle\Domain\Contract\SenderDirectoryInterface; null to know no directory, and so check no author.')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('scanner')
                    ->info('The service of a Phil\UploadScan\Contract\Scanner that scans attachments; null to scan none, every attachment then counting as not scanned.')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->enumNode('on_scan_error')
                    ->info('What becomes of an attachment that could not be scanned: rejected, or accepted flagged; its message is held either way.')
                    ->values([OnScanError::Reject->value, OnScanError::AcceptAndFlag->value])
                    ->defaultValue(OnScanError::Reject->value)
                ->end()
                ->integerNode('max_bytes')
                    ->info('The largest message received, in bytes.')
                    ->min(1024)
                    ->max(67_108_864)
                    ->defaultValue(self::DEFAULT_MAX_BYTES)
                ->end()
                ->integerNode('max_depth')
                    ->info('How deeply the parts of a message nest, the message itself counted: a deeper message is held for the reason too_deeply_nested.')
                    ->min(2)
                    ->max(64)
                    ->defaultValue(self::DEFAULT_MAX_DEPTH)
                ->end()
                ->scalarNode('public_suffix_list')
                    ->info("The file of the public suffix list (https://publicsuffix.org/list/public_suffix_list.dat), which the application keeps up to date, for DKIM and SPF to align as DMARC relaxed alignment does; null to align only the author's domain and its parents.")
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('reply_secret')
                    ->info('The secret of the signed reply addresses, at least 32 bytes, such as "%env(INBOUND_MAIL_REPLY_SECRET)%"; null to write and read none.')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('store')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('type')
                            ->info('Where raw messages are kept: files of a directory, memory (tests only), or the service "service" names.')
                            ->values(['filesystem', 'memory', 'service'])
                            ->defaultValue('filesystem')
                        ->end()
                        ->scalarNode('service')
                            ->info('The service of a Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface, for the type "service".')
                            ->defaultNull()
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('directory')
                            ->info('The directory of the filesystem store.')
                            ->defaultValue('%kernel.project_dir%/var/inbound-mail')
                            ->cannotBeEmpty()
                        ->end()
                        ->booleanNode('encrypt')
                            ->info("Whether the filesystem store seals messages through Symfony's KeyManagement component, under the master key \"key\" names; false keeps them in clear.")
                            ->defaultTrue()
                        ->end()
                        ->scalarNode('key')
                            ->info('The name of the master key of the KMS that seals the messages; required while "encrypt" is on.')
                            ->defaultNull()
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('kms')
                            ->info('The service of a client of the KeyManagement component, such as "key_management.<client>"; null for its default client.')
                            ->defaultNull()
                            ->cannotBeEmpty()
                        ->end()
                        ->scalarNode('retention')
                            ->info('How long a raw message is kept, an ISO 8601 duration of at least one hour; phil:inbound-mail:incinerate removes the older ones.')
                            ->defaultValue('P30D')
                            ->validate()
                                ->ifTrue(static fn (mixed $retention): bool => !self::isRetention($retention))
                                ->thenInvalid('The retention is an ISO 8601 duration of at least one hour, such as "P30D"; %s is not.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('webhook')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('tolerance')
                            ->info("How many seconds a signature of the webhook, or of Mailgun's, stays valid, either way.")
                            ->min(30)
                            ->max(3600)
                            ->defaultValue(300)
                        ->end()
                        ->arrayNode('ses')
                            ->info('The webhook of Amazon SES through SNS, which fetches the signing certificates and confirms the subscriptions.')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('http_client')->info('The service of the HTTP client that reaches Amazon SNS.')->defaultValue('http_client')->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('imap')
                    ->info('The mailbox phil:inbound-mail:fetch reads, over implicit TLS, the certificate checked.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('host')->isRequired()->cannotBeEmpty()->end()
                        ->integerNode('port')->min(1)->max(65_535)->defaultValue(993)->end()
                        ->scalarNode('user')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('password')->info('Such as "%env(INBOUND_MAIL_IMAP_PASSWORD)%".')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('folder')->defaultValue('INBOX')->cannotBeEmpty()->end()
                        ->booleanNode('delete')->info('Whether a message kept is deleted from the mailbox, instead of marked read.')->defaultFalse()->end()
                        ->integerNode('limit')->info('How many messages one reading takes at most.')->min(1)->max(FetchCommand::MAX_LIMIT)->defaultValue(50)->end()
                    ->end()
                ->end()
                ->arrayNode('helpdesk')
                    ->info('The handler Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies, which files the mail of a route into phil/helpdesk-bundle.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('queue')->info('The queue a mail that answers no request opens one in.')->defaultValue('support')->cannotBeEmpty()->end()
                        ->scalarNode('requesters')->info('The service of a Phil\InboundMailBundle\Infrastructure\Helpdesk\RequesterDirectoryInterface.')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('subject_window')
                            ->info('How recently a request changed to take a reply by its subject alone, an ISO 8601 duration; null to never file by subject.')
                            ->defaultValue('P90D')
                            ->validate()
                                ->ifTrue(static fn (mixed $window): bool => null !== $window && !self::isDuration($window))
                                ->thenInvalid('The subject window is an ISO 8601 duration, such as "P90D"; %s is not.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('routes')
                    ->info('The routes, tried in their order: the first that takes one of the recipients wins.')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('name')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('address')->info('"local@domain", with every sub-address of the local part, or "*@domain".')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('handler')->info('The service of a Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface.')->isRequired()->cannotBeEmpty()->end()
                        ->end()
                    ->end()
                    ->defaultValue([])
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, trusted_servers: list<string>, unauthenticated: string, unknown_sender: string, sender_directory: ?string, scanner: ?string, on_scan_error: string, max_bytes: int, max_depth: int, public_suffix_list: ?string, reply_secret: ?string, store: array{type: string, service: ?string, directory: string, encrypt: bool, key: ?string, kms: ?string, retention: string}, webhook: array{tolerance: int, ses: array{enabled: bool, http_client: string}}, imap: array{enabled: bool, host?: string, port: int, user?: string, password?: string, folder: string, delete: bool, limit: int}, helpdesk: array{enabled: bool, queue: string, requesters?: string, subject_window: ?string}, routes: list<array{name: string, address: string, handler: string}>} $config */
        $builder->setParameter('phil_inbound_mail.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set('phil_inbound_mail.clock', NativeClock::class);
        $services->set('phil_inbound_mail.reader', MimeReader::class)
            ->args([new Definition(Limits::class, ['$maxBytes' => $config['max_bytes'], '$maxDepth' => $config['max_depth']])]);

        $services->set(Router::class)->args([$this->routes($config['routes'])]);
        $services->set(ScreeningPolicy::class)->args([
            array_values(array_unique($config['trusted_servers'])),
            Action::from($config['unauthenticated']),
            Action::from($config['unknown_sender']),
            new Definition(ScanPolicy::class, [OnScanError::from($config['on_scan_error'])]),
            null === $config['public_suffix_list'] ? null : new Definition(PublicSuffixList::class, [$config['public_suffix_list']])->setFactory([PublicSuffixList::class, 'fromFile']),
        ]);

        $this->store($config['store'], $services, $builder);

        $handlers = [];

        foreach ($config['routes'] as $route) {
            $handlers[$route['handler']] = new Reference($route['handler']);
        }

        if (null !== $config['reply_secret']) {
            $services->set(ReplyAddresses::class)->args([$config['reply_secret']])->public();
        }

        $services->set(InboundMailReceiver::class)
            ->args([
                new Reference('phil_inbound_mail.reader'),
                new Reference(RawMessageStoreInterface::class),
                new Reference(Router::class),
                new Reference(ScreeningPolicy::class),
                new ServiceLocatorArgument($handlers),
                new Reference('phil_inbound_mail.clock'),
                $config['max_bytes'],
                null === $config['scanner'] ? null : new Reference($config['scanner']),
                null === $config['sender_directory'] ? null : new Reference($config['sender_directory']),
                null === $config['reply_secret'] ? null : new Reference(ReplyAddresses::class),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                $config['max_depth'],
            ])
            ->public();

        $services->set(ReceiveCommand::class)
            ->args([new Reference(InboundMailReceiver::class), $config['max_bytes']])
            ->tag('console.command', ['command' => 'phil:inbound-mail:receive']);
        $services->set(IncinerateCommand::class)
            ->args([new Reference(RawMessageStoreInterface::class), new Reference('phil_inbound_mail.clock'), new Definition(DateInterval::class, [$config['store']['retention']])])
            ->tag('console.command', ['command' => 'phil:inbound-mail:incinerate']);
        $services->set(ReplayCommand::class)
            ->args([new Reference(InboundMailReceiver::class), new Reference(RawMessageStoreInterface::class), new Reference('phil_inbound_mail.clock')])
            ->tag('console.command', ['command' => 'phil:inbound-mail:replay']);

        if ($config['imap']['enabled']) {
            $imap = $config['imap'];
            $services->set(ImapMailbox::class)
                ->factory([ImapMailbox::class, 'overTls'])
                ->args([$imap['host'] ?? '', $imap['port'], $imap['user'] ?? '', $imap['password'] ?? '', $imap['folder'], $imap['delete']])
                ->tag('kernel.reset', ['method' => 'reset']);
            $services->set(FetchCommand::class)
                ->args([new Reference(ImapMailbox::class), new Reference(InboundMailReceiver::class), $imap['limit']])
                ->tag('console.command', ['command' => 'phil:inbound-mail:fetch']);
        }

        if ($config['helpdesk']['enabled']) {
            $helpdesk = $config['helpdesk'];
            $services->set(HelpdeskReplies::class)->args([
                new Reference(Helpdesk::class),
                new Reference(Conversations::class),
                new Reference($helpdesk['requesters'] ?? ''),
                new Definition(QueueName::class, [$helpdesk['queue']])->setFactory([QueueName::class, 'fromString']),
                new Reference('phil_inbound_mail.clock'),
                null === $helpdesk['subject_window'] ? null : new Definition(DateInterval::class, [$helpdesk['subject_window']]),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]);
        }

        if ($this->webhook ?? class_exists(AbstractRequestParser::class)) {
            $services->set(RawMimeRequestParser::class)->args([
                new Reference(InboundMailReceiver::class),
                new Reference('phil_inbound_mail.clock'),
                $config['max_bytes'],
                $config['webhook']['tolerance'],
            ]);
            $services->set(PostmarkRequestParser::class)->args([new Reference(InboundMailReceiver::class), $config['max_bytes']]);
            $services->set(MailgunRequestParser::class)->args([
                new Reference(InboundMailReceiver::class),
                new Reference('phil_inbound_mail.clock'),
                $config['max_bytes'],
                $config['webhook']['tolerance'],
            ]);

            if ($config['webhook']['ses']['enabled']) {
                $services->set(SesRequestParser::class)->args([new Reference(InboundMailReceiver::class), new Reference($config['webhook']['ses']['http_client'])]);
            }

            $consumer = $services->set(InboundMailConsumer::class)->args([new Reference(InboundMailReceiver::class)]);

            foreach ([self::WEBHOOK, self::WEBHOOK_POSTMARK, self::WEBHOOK_MAILGUN, self::WEBHOOK_SES] as $name) {
                $consumer->tag('remote_event.consumer', ['consumer' => $name]);
            }
        }
    }

    /**
     * @param list<array{name: string, address: string, handler: string}> $routes
     *
     * @return list<Definition>
     */
    private function routes(array $routes): array
    {
        try {
            new Router(array_map(static fn (array $route): Route => new Route($route['name'], $route['address'], $route['handler']), $routes));
        } catch (InvalidRoute $invalidRoute) {
            throw new InvalidConfigurationException('phil_inbound_mail.routes: '.$invalidRoute->getMessage(), previous: $invalidRoute);
        }

        return array_map(static fn (array $route): Definition => new Definition(Route::class, [$route['name'], $route['address'], $route['handler']]), $routes);
    }

    /**
     * @param array{type: string, service: ?string, directory: string, encrypt: bool, key: ?string, kms: ?string, retention: string} $store
     */
    private function store(array $store, ServicesConfigurator $services, ContainerBuilder $builder): void
    {
        if ('service' === $store['type']) {
            if (null === $store['service']) {
                throw new InvalidConfigurationException('phil_inbound_mail.store.service names the store service when the type is "service".');
            }

            $builder->setAlias(RawMessageStoreInterface::class, $store['service']);

            return;
        }

        if ('memory' === $store['type']) {
            $services->set(InMemoryRawMessageStore::class);
            $builder->setAlias(RawMessageStoreInterface::class, InMemoryRawMessageStore::class);

            return;
        }

        $sealer = null;

        if ($store['encrypt']) {
            if (null === $store['key']) {
                throw new InvalidConfigurationException('phil_inbound_mail.store.key names the master key of the KMS that seals the raw messages; set it, or set "encrypt" to false to keep them in clear.');
            }

            $services->set(KeyManagementSealer::class)->args([new Reference($store['kms'] ?? DataKeyGeneratorInterface::class), $store['key']]);
            $builder->setAlias(RawMessageSealerInterface::class, KeyManagementSealer::class);
            $sealer = new Reference(RawMessageSealerInterface::class);
        }

        $services->set(FilesystemRawMessageStore::class)->args([$store['directory'], $sealer]);
        $builder->setAlias(RawMessageStoreInterface::class, FilesystemRawMessageStore::class);
    }

    /**
     * Whether a retention is an ISO 8601 duration of at least one hour.
     */
    private static function isRetention(mixed $retention): bool
    {
        return self::isDuration($retention) && new DateTimeImmutable('@0')->add(new DateInterval($retention))->getTimestamp() >= 3600;
    }

    /**
     * @phpstan-assert-if-true string $duration
     */
    private static function isDuration(mixed $duration): bool
    {
        if (!\is_string($duration)) {
            return false;
        }

        try {
            new DateInterval($duration);
        } catch (Exception) {
            return false;
        }

        return true;
    }
}
