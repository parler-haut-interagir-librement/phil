<?php

declare(strict_types=1);

namespace Phil\ForumBundle;

use LogicException;
use Override;
use Phil\DoctrineBehaviours\CorrectionWindow;
use Phil\DoctrineBehaviours\RefuseVersionRestore;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use Phil\ForumBundle\Application\Board;
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Application\Contract\InteractionsInterface;
use Phil\ForumBundle\Application\Contract\NewcomersInterface;
use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Application\PostingRules;
use Phil\ForumBundle\Application\ReadMarks;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Splits;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Application\Votes;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Infrastructure\Console\MaintainCommand;
use Phil\ForumBundle\Infrastructure\Defaults\AllInteractions;
use Phil\ForumBundle\Infrastructure\Defaults\NoNewcomers;
use Phil\ForumBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use Phil\ForumBundle\Infrastructure\Memory\InMemoryForumRepository;
use Phil\ForumBundle\Infrastructure\Policy\OpenForumPolicy;
use Phil\ForumBundle\Integration\Moderation\ForumPostTarget;
use Phil\ForumBundle\Integration\Moderation\ForumThreadTarget;
use Phil\ForumBundle\Integration\Privacy\ForumPrivacy;
use Phil\ForumBundle\Integration\TrustLevels\TrustLevelsNewcomers;
use Phil\ForumBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\Ranking\Ranker;
use Phil\TrustLevels\TrustLevels;
use Phil\UserBlocks\UserBlocks;
use ReflectionClass;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;

/**
 * Forums in a Symfony application: a tree of forums, threads holding a link, a text or both, replies that keep the
 * post they answer, votes, read marks, the Hot key of phil/ranking, slow mode, timers, archiving, the limits of new
 * accounts, merges and splits, the command `phil:forum:maintain`, and the queue of phil/moderation-bundle when it is
 * installed.
 *
 * ```yaml
 * phil_forum:
 *     policy: App\Forum\CoursePolicy
 *     newcomers:
 *         trust_levels: Phil\TrustLevels\TrustLevels
 *     user_blocks: Phil\UserBlocks\UserBlocks
 *     moderation: true
 * ```
 */
final class PhilForumBundle extends AbstractBundle
{
    /** The privilege of phil/trust-levels that ends the limits of a new account by default. */
    public const string PRIVILEGE = 'post_links';

    #[Override]
    protected string $extensionAlias = 'phil_forum';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the forums are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a ForumPolicyInterface, that decides who reads, starts threads, replies, votes and moderates; when null, every member does all but moderate, and the moderators below moderate.')
                    ->defaultNull()
                ->end()
                ->arrayNode('moderators')
                    ->info('The members who moderate every forum when no policy is named.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('forum_moderators')
                    ->info('The members who moderate a forum and the forums under it, by forum key, when no policy is named.')
                    ->useAttributeAsKey('forum')
                    ->arrayPrototype()
                        ->scalarPrototype()->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->scalarNode('ranker')
                    ->info('The service, a Phil\Ranking\Ranker, that computes the Hot key and sorts the replies by votes; one with the default policy when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('newcomers')
                    ->info('The limits of new accounts, which the moderators of a forum skip.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('service')
                            ->info('The service, a NewcomersInterface, that names the new accounts; no account is new when null and no trust levels are named.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('trust_levels')
                            ->info('The service, a Phil\TrustLevels\TrustLevels, whose levels name the new accounts: those without the privilege below.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('privilege')
                            ->info('The privilege of phil/trust-levels that ends the limits.')
                            ->cannotBeEmpty()
                            ->defaultValue(self::PRIVILEGE)
                        ->end()
                        ->integerNode('threads_per_day')
                            ->info('The threads a new account starts in 24 hours.')
                            ->defaultValue(3)
                            ->min(0)
                            ->max(PostingRules::MAX_PER_DAY)
                        ->end()
                        ->integerNode('replies_per_day')
                            ->info('The replies a new account posts in 24 hours.')
                            ->defaultValue(20)
                            ->min(0)
                            ->max(PostingRules::MAX_PER_DAY)
                        ->end()
                        ->booleanNode('links')
                            ->info('Whether a new account posts links.')
                            ->defaultFalse()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $newcomers): bool => null !== $newcomers['service'] && null !== $newcomers['trust_levels'])
                        ->thenInvalid('Name newcomers.service or newcomers.trust_levels, not both.')
                    ->end()
                ->end()
                ->scalarNode('user_blocks')
                    ->info('The service, a Phil\UserBlocks\UserBlocks, whose blocks refuse replies between two members; none when null.')
                    ->defaultNull()
                ->end()
                ->booleanNode('moderation')
                    ->info('Registers the threads and replies as targets of the queue of phil/moderation-bundle: "forum.thread" and "forum.post".')
                    ->defaultFalse()
                ->end()
                ->integerNode('correction_seconds')
                    ->info('How long after its publication the author of a post corrects it without leaving a former text nor the mention "edited", as long as nobody replied; 0 keeps every former text.')
                    ->defaultValue(CorrectionWindow::DEFAULT_SECONDS)
                    ->min(0)
                    ->max(CorrectionWindow::MAX_SECONDS)
                ->end()
                ->booleanNode('privacy')
                    ->info('Answers the access and erasure requests of phil/privacy-bundle, the data subject being the member.')
                    ->defaultFalse()
                ->end()
                ->scalarNode('stand_in')
                    ->info('The member the threads and replies of an erased account are given to.')
                    ->cannotBeEmpty()
                    ->defaultValue(ForumMaintenance::STAND_IN)
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $version = new ReflectionClass(RecordVersion::class);
            $container->extension('doctrine', ['orm' => ['mappings' => [
                'PhilForumBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Domain/Model',
                    'prefix' => 'Phil\ForumBundle\Domain\Model',
                ],
                // The name phil/doctrine-behaviours-bundle gives the same mapping, so that the two are one.
                'PhilDoctrineBehaviours' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => \dirname((string) $version->getFileName()),
                    'prefix' => $version->getNamespaceName(),
                ],
            ]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, moderators: list<string>, forum_moderators: array<string, list<string>>, ranker: ?string, newcomers: array{service: ?string, trust_levels: ?string, privilege: string, threads_per_day: int, replies_per_day: int, links: bool}, user_blocks: ?string, moderation: bool, correction_seconds: int, privacy: bool, stand_in: string} $config */
        $builder->setParameter('phil_forum.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryForumRepository::class);
            $services->alias(ForumRepositoryInterface::class, InMemoryForumRepository::class)->public();
        } else {
            $entityManager = new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']));
            $services->set('phil_forum.versions', Versions::class)->args([$entityManager, new Reference('phil_forum.clock'), inline_service(RefuseVersionRestore::class)]);
            $services->set('phil_forum.version_store', VersionStore::class)->args([$entityManager]);
            $services->set(DoctrineForumRepository::class)->args([$entityManager, new Reference('phil_forum.versions'), new Reference('phil_forum.version_store')]);
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->alias(ForumRepositoryInterface::class, DoctrineForumRepository::class)->public();
        }

        if (null === $config['policy']) {
            $services->set(OpenForumPolicy::class)->args([$config['moderators'], $config['forum_moderators']]);
            $services->alias(ForumPolicyInterface::class, OpenForumPolicy::class)->public();
        } else {
            $services->alias(ForumPolicyInterface::class, $config['policy'])->public();
        }

        $this->newcomers($config['newcomers'], $container);
        $this->interactions($config['user_blocks'], $container);

        if (null === $config['ranker']) {
            $services->set('phil_forum.ranker', Ranker::class);
        } else {
            $services->alias('phil_forum.ranker', $config['ranker']);
        }

        $repository = new Reference(ForumRepositoryInterface::class);
        $board = new Reference(Board::class);
        $rules = new Reference(PostingRules::class);
        $ranker = new Reference('phil_forum.ranker');
        $clock = new Reference('phil_forum.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_forum.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Board::class)->args([$repository, new Reference(ForumPolicyInterface::class), $ranker, inline_service(CorrectionWindow::class)->args([$config['correction_seconds']])]);
        $services->set(PostingRules::class)->args([
            $repository,
            new Reference(NewcomersInterface::class),
            new Reference(InteractionsInterface::class),
            $config['newcomers']['threads_per_day'],
            $config['newcomers']['replies_per_day'],
            $config['newcomers']['links'],
        ]);
        $services->set(Forums::class)->args([$board])->public();
        $services->set(Threads::class)->args([$board, $rules, $clock, $events])->public();
        $services->set(Replies::class)->args([$board, $rules, $clock, $events])->public();
        $services->set(Votes::class)->args([$board, $clock])->public();
        $services->set(Splits::class)->args([$board, $clock, $events])->public();
        $services->set(ReadMarks::class)->args([$board, $clock])->public();
        $services->set(ForumPages::class)->args([$board, $ranker, $clock])->public();
        $services->set(ForumMaintenance::class)->args([$board, $clock, $events, $config['stand_in']])->public();

        if (class_exists(Command::class)) {
            $services->set(MaintainCommand::class)
                ->args([new Reference(ForumMaintenance::class)])
                ->tag('console.command', ['command' => MaintainCommand::NAME, 'description' => MaintainCommand::DESCRIPTION]);
        }

        if ($config['moderation']) {
            if (!interface_exists(ModerationTarget::class)) {
                throw new LogicException('phil_forum.moderation needs phil/moderation-bundle: composer require phil/moderation-bundle.');
            }

            $services->set(ForumThreadTarget::class)->args([$repository, new Reference(Threads::class), new Reference(ForumPostTarget::class)])->autoconfigure();
            $services->set(ForumPostTarget::class)->args([$repository, new Reference(Replies::class)])->autoconfigure();
        }

        if ($config['privacy']) {
            if (!interface_exists(PersonalDataEraser::class)) {
                throw new LogicException('phil_forum.privacy needs phil/privacy-bundle: composer require phil/privacy-bundle.');
            }

            $services->set(ForumPrivacy::class)->args([new Reference(ForumMaintenance::class)])->tag('phil_privacy.eraser')->tag('phil_privacy.exporter');
        }
    }

    /**
     * @param array{service: ?string, trust_levels: ?string, privilege: string, threads_per_day: int, replies_per_day: int, links: bool} $newcomers
     */
    private function newcomers(array $newcomers, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if (null !== $newcomers['service']) {
            $services->alias(NewcomersInterface::class, $newcomers['service'])->public();

            return;
        }

        if (null === $newcomers['trust_levels']) {
            $services->set(NoNewcomers::class);
            $services->alias(NewcomersInterface::class, NoNewcomers::class)->public();

            return;
        }

        if (!class_exists(TrustLevels::class)) {
            throw new LogicException('phil_forum.newcomers.trust_levels needs phil/trust-levels: composer require phil/trust-levels.');
        }

        $services->set(TrustLevelsNewcomers::class)->args([new Reference($newcomers['trust_levels']), $newcomers['privilege']]);
        $services->alias(NewcomersInterface::class, TrustLevelsNewcomers::class)->public();
    }

    private function interactions(?string $userBlocks, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if (null === $userBlocks) {
            $services->set(AllInteractions::class);
            $services->alias(InteractionsInterface::class, AllInteractions::class)->public();

            return;
        }

        if (!class_exists(UserBlocks::class)) {
            throw new LogicException('phil_forum.user_blocks needs phil/user-blocks: composer require phil/user-blocks.');
        }

        $services->set(UserBlocksInteractions::class)->args([new Reference($userBlocks)]);
        $services->alias(InteractionsInterface::class, UserBlocksInteractions::class)->public();
    }
}
