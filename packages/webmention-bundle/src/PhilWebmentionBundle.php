<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle;

use LogicException;
use Override;
use Phil\CommentsBundle\Application\Comments;
use Phil\CommentsBundle\Application\DefaultCommentPolicy;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Domain\Repository\ThreadRepository;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\Reports;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Phil\WebmentionBundle\Application\AddressSubjects;
use Phil\WebmentionBundle\Application\AuthorMentions;
use Phil\WebmentionBundle\Application\Contract\ApprovalPolicy;
use Phil\WebmentionBundle\Application\Contract\TargetPolicy;
use Phil\WebmentionBundle\Application\Event\MentionHeld;
use Phil\WebmentionBundle\Application\Event\MentionShown;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Application\HostTargetPolicy;
use Phil\WebmentionBundle\Application\MentionEvents;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Application\Receiver;
use Phil\WebmentionBundle\Application\Retention;
use Phil\WebmentionBundle\Application\Sending\EndpointDiscovery;
use Phil\WebmentionBundle\Application\Sending\Sender;
use Phil\WebmentionBundle\Application\TrustedSources;
use Phil\WebmentionBundle\Application\Verifier;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Infrastructure\Comments\MentionAuthors;
use Phil\WebmentionBundle\Infrastructure\Comments\RepliesAsComments;
use Phil\WebmentionBundle\Infrastructure\Console\PurgeCommand;
use Phil\WebmentionBundle\Infrastructure\Console\VerifyCommand;
use Phil\WebmentionBundle\Infrastructure\Doctrine\DbalMentionStore;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionSchemaListener;
use Phil\WebmentionBundle\Infrastructure\Http\AdvertiseListener;
use Phil\WebmentionBundle\Infrastructure\Http\ReceiveController;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Infrastructure\Moderation\MentionTarget;
use Phil\WebmentionBundle\Infrastructure\Moderation\QueueHeldMention;
use Phil\WebmentionBundle\Infrastructure\Privacy\WebmentionPrivacy;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends and receives Webmentions, alongside ActivityPub: the endpoint keeps each mention received for verification,
 * `phil:webmention:verify` reads the sources through phil/safe-http, the approval policy shows or holds them, and the
 * sender tells the pages a content links to. `phil:webmention:purge` erases the discarded mentions past their retention.
 *
 * With phil/moderation-bundle registered, a held mention waits in its one queue; with phil/comments-bundle registered
 * and `comments.subjects` named, a shown reply becomes a comment of the page's resource. With phil/privacy-bundle
 * installed, the mentions of a person are part of the requests about them.
 *
 * ```yaml
 * phil_webmention:
 *     hosts: [example.com]
 *     trusted_sources: [friend.example]
 *     comments:
 *         subjects: App\Webmention\PageSubjects
 * ```
 *
 * @phpstan-type Config array{enabled: bool, hosts: list<string>, trusted_sources: list<string>, approve_all: bool, max_due: positive-int, max_targets: positive-int, retention_days: positive-int, advertise: bool, user_agent: string, timeout: float, max_bytes: int, store: string, connection: string, comments: array{subjects: ?string}, privacy: array{subjects: ?string}}
 */
final class PhilWebmentionBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_webmention';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->arrayNode('hosts')
                    ->info('The hosts of the site whose pages accept mentions; none accepts nothing.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue([])
                ->end()
                ->arrayNode('trusted_sources')
                    ->info('The domains whose mentions are shown at once, subdomains included; the others are held for a moderator.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue([])
                ->end()
                ->booleanNode('approve_all')
                    ->info('Shows every verified mention at once, for a site that moderates after the fact.')
                    ->defaultFalse()
                ->end()
                ->integerNode('max_due')
                    ->info('How many mentions may wait for verification; past it, the endpoint answers 429.')
                    ->min(1)
                    ->defaultValue(1000)
                ->end()
                ->integerNode('max_targets')
                    ->info('How many targets a sending tells, at most, for one content.')
                    ->min(1)
                    ->defaultValue(50)
                ->end()
                ->integerNode('retention_days')
                    ->info('How many days a rejected or gone mention is kept before phil:webmention:purge erases it.')
                    ->min(1)
                    ->defaultValue(Retention::DEFAULT_DAYS)
                ->end()
                ->booleanNode('advertise')
                    ->info('Names the endpoint by a Link header on the HTML pages that accept mentions.')
                    ->defaultTrue()
                ->end()
                ->scalarNode('user_agent')
                    ->info('The User-Agent of the reads and sendings.')
                    ->cannotBeEmpty()
                    ->defaultValue('PhilWebmention/0.1')
                ->end()
                ->floatNode('timeout')
                    ->info('How many seconds another site may stay silent; a whole read lasts twice that at most.')
                    ->min(0.1)
                    ->max(Limits::MAX_TIMEOUT)
                    ->defaultValue(5.0)
                ->end()
                ->integerNode('max_bytes')
                    ->info('How many bytes of a page are read, at most.')
                    ->min(Limits::MIN_BYTES)
                    ->max(Limits::MAX_BYTES)
                    ->defaultValue(1_048_576)
                ->end()
                ->enumNode('store')
                    ->info('Where the mentions are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the table.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->arrayNode('comments')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('subjects')
                            ->info('The service, a CommentSubjects, that names the resource of a page: its shown replies become comments of phil/comments-bundle. None keeps them mentions.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->info('The export and the erasure through phil/privacy-bundle.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('subjects')
                            ->info('The service, a MentionSubjects, that gives the addresses of the person a request is about. None reads the identifier of the request as their address.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_webmention.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryMentionStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(MentionStore::class, InMemoryMentionStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalMentionStore::class)->args([$connection]);
            $services->alias(MentionStore::class, DbalMentionStore::class)->public();
            $services->set(MentionSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $services->set('phil_webmention.limits', Limits::class)
            ->args([$config['timeout'], 2 * $config['timeout'], $config['max_bytes'], 3, $config['user_agent']]);
        $services->set('phil_webmention.http_client', SafeHttpClient::class)
            ->args([null, new Reference('phil_webmention.limits')])
            ->tag('kernel.reset', ['method' => 'reset']);

        $services->set(HostTargetPolicy::class)->args([array_values(array_unique($config['hosts']))]);
        $services->alias(TargetPolicy::class, HostTargetPolicy::class);
        $services->set(TrustedSources::class)->args([array_values(array_unique($config['trusted_sources'])), $config['approve_all']]);
        $services->alias(ApprovalPolicy::class, TrustedSources::class);

        $services->set(Receiver::class)
            ->args([new Reference(MentionStore::class), new Reference(TargetPolicy::class), new Reference(ClockInterface::class), $config['max_due']])
            ->public();
        $services->set(MentionEvents::class)->args([new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $services->set(Verifier::class)
            ->args([new Reference(MentionStore::class), new Reference('phil_webmention.http_client'), new Reference(ApprovalPolicy::class), new Reference(ClockInterface::class), new Reference(MentionEvents::class)])
            ->public();
        $services->set(Mentions::class)->args([new Reference(MentionStore::class), new Reference(MentionEvents::class)])->public();
        $services->set(Retention::class)->args([new Reference(MentionStore::class), new Reference(ClockInterface::class), $config['retention_days']])->public();
        $services->set(EndpointDiscovery::class)->args([new Reference('phil_webmention.http_client')]);
        $services->set(Sender::class)
            ->args([new Reference('phil_webmention.http_client'), new Reference(EndpointDiscovery::class), $config['max_targets']])
            ->public();

        $services->set(ReceiveController::class)->args([new Reference(Receiver::class)])->tag('controller.service_arguments');
        $services->set(VerifyCommand::class)
            ->args([new Reference(Verifier::class)])
            ->tag('console.command', ['command' => 'phil:webmention:verify', 'description' => 'Verifies the Webmentions received and not yet verified']);
        $services->set(PurgeCommand::class)
            ->args([new Reference(Retention::class)])
            ->tag('console.command', ['command' => 'phil:webmention:purge', 'description' => 'Erases the rejected and gone Webmentions past their retention']);

        if ($config['advertise']) {
            $services->set(AdvertiseListener::class)
                ->args([new Reference(TargetPolicy::class), new Reference('router')])
                ->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE]);
        }

        $bundles = $builder->hasParameter('kernel.bundles') ? (array) $builder->getParameter('kernel.bundles') : [];

        if (interface_exists(ModerationTarget::class) && \array_key_exists('PhilModerationBundle', $bundles)) {
            $services->set(MentionTarget::class)->args([new Reference(Mentions::class)])->tag('phil_moderation.target');
            $services->set(QueueHeldMention::class)
                ->args([new Reference(Reports::class)])
                ->tag('kernel.event_listener', ['event' => MentionHeld::class]);
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(AuthorMentions::class)->args([new Reference(MentionStore::class), new Reference(Mentions::class)]);
            $services->set(AddressSubjects::class);
            $services->set(WebmentionPrivacy::class)
                ->args([new Reference(AuthorMentions::class), new Reference($config['privacy']['subjects'] ?? AddressSubjects::class)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }

        if (null !== $config['comments']['subjects']) {
            if (!class_exists(Comments::class) || !\array_key_exists('PhilCommentsBundle', $bundles)) {
                throw new LogicException('"phil_webmention.comments.subjects" turns replies into comments of phil/comments-bundle: register its bundle, or leave the option out.');
            }

            // Comments::delete() asks the policy of the application, which may refuse a page closed to comments.
            $services->set('phil_webmention.comment_withdrawals', Comments::class)
                ->args([new Reference(ThreadRepository::class), new Reference(CommentRepository::class), new Reference(ClockInterface::class), new Definition(DefaultCommentPolicy::class), null, new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
            $services->set(RepliesAsComments::class)
                ->args([new Reference(MentionStore::class), new Reference(Comments::class), new Reference($config['comments']['subjects']), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference('phil_webmention.comment_withdrawals')])
                ->tag('kernel.event_listener', ['event' => MentionShown::class, 'method' => 'shown'])
                ->tag('kernel.event_listener', ['event' => MentionWithdrawn::class, 'method' => 'withdrawn']);
            $services->set(MentionAuthors::class)->args([new Reference(MentionStore::class)])->public();
        }
    }
}
