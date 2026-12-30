<?php

declare(strict_types=1);

namespace Phil\QaBundle;

use LogicException;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\QaBundle\Application\AllInteractions;
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\Contract\InteractionsInterface;
use Phil\QaBundle\Application\Contract\QaPolicyInterface;
use Phil\QaBundle\Application\Contract\RecognitionsInterface;
use Phil\QaBundle\Application\Posts;
use Phil\QaBundle\Application\QaMaintenance;
use Phil\QaBundle\Application\QaPages;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;
use Phil\QaBundle\Domain\Contract\AuthoredPostsInterface;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository;
use Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy;
use Phil\QaBundle\Infrastructure\Recognition\NoRecognitions;
use Phil\QaBundle\Integration\Privacy\QaPrivacy;
use Phil\QaBundle\Integration\Reputation\ReputationRecognitions;
use Phil\QaBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\Ranking\Ranker;
use Phil\Reputation\Reputation;
use Phil\UserBlocks\UserBlocks;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Questions and answers in a Symfony application: questions, answers and votes in Doctrine, the accepted answer, the
 * closing of duplicates, the Hot key of phil/ranking, and the recognitions of phil/reputation and the blocks of
 * phil/user-blocks when their services are named.
 *
 * ```yaml
 * phil_qa:
 *     policy: App\Qa\CoursePolicy
 *     reputation:
 *         service: Phil\Reputation\Reputation
 *     reminder_days: 7
 * ```
 */
final class PhilQaBundle extends AbstractBundle
{
    private const string KIND = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    public const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_qa';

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
                    ->info('Where the questions are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a QaPolicyInterface, that decides who asks, answers, votes and moderates; when null, everyone asks, answers and votes, and the moderators below moderate.')
                    ->defaultNull()
                ->end()
                ->arrayNode('moderators')
                    ->info('The members who moderate every section when no policy is named.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->scalarNode('ranker')
                    ->info('The service, a Phil\Ranking\Ranker, that computes the Hot key and sorts the answers; one with the default policy when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('reputation')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('service')
                            ->info('The service, a Phil\Reputation\Reputation, in which votes and acceptances recognize the authors; none when null.')
                            ->defaultNull()
                        ->end()
                        ->arrayNode('kinds')
                            ->info('The kind of recognition of each reason; a reason set to null gives no reputation.')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('question_upvoted')->defaultValue(ReputationRecognitions::DEFAULT_KINDS['question_upvoted'])->end()
                                ->scalarNode('answer_upvoted')->defaultValue(ReputationRecognitions::DEFAULT_KINDS['answer_upvoted'])->end()
                                ->scalarNode('answer_accepted')->defaultValue(ReputationRecognitions::DEFAULT_KINDS['answer_accepted'])->end()
                            ->end()
                            ->validate()
                                ->ifTrue(static fn (array $kinds): bool => [] !== array_filter($kinds, static fn (mixed $kind): bool => null !== $kind && (!\is_string($kind) || 1 !== preg_match(self::KIND, $kind))))
                                ->thenInvalid('A kind of recognition is a lowercase letter then up to 63 lowercase letters, digits or "_".')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('user_blocks')
                    ->info('The service, a Phil\UserBlocks\UserBlocks, whose blocks refuse the answers and votes between two members; none when null.')
                    ->defaultNull()
                ->end()
                ->booleanNode('one_answer_per_member')
                    ->info('Whether a member answers a question once, and revises that answer afterwards.')
                    ->defaultTrue()
                ->end()
                ->integerNode('reminder_days')
                    ->info('The days after which an answered question without an accepted answer reminds its author, once; never when null.')
                    ->defaultNull()
                    ->min(1)
                    ->max(QaMaintenance::MAX_REMINDER_DAYS)
                ->end()
                ->scalarNode('stand_in')
                    ->info('The member the questions and answers of an erased account are given to.')
                    ->cannotBeEmpty()
                    ->defaultValue(QaMaintenance::STAND_IN)
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilQaBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\QaBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, moderators: list<string>, ranker: ?string, reputation: array{service: ?string, kinds: array<string, ?string>}, user_blocks: ?string, one_answer_per_member: bool, reminder_days: ?int, stand_in: string} $config */
        $builder->setParameter('phil_qa.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryQuestionRepository::class);
            $services->alias(QuestionRepositoryInterface::class, InMemoryQuestionRepository::class)->public();
            $services->alias(AuthoredPostsInterface::class, InMemoryQuestionRepository::class);
        } else {
            $services->set(DoctrineQuestionRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->alias(QuestionRepositoryInterface::class, DoctrineQuestionRepository::class)->public();
            $services->alias(AuthoredPostsInterface::class, DoctrineQuestionRepository::class);
        }

        if (null === $config['policy']) {
            $services->set(OpenQaPolicy::class)->args([$config['moderators']]);
            $services->alias(QaPolicyInterface::class, OpenQaPolicy::class)->public();
        } else {
            $services->alias(QaPolicyInterface::class, $config['policy'])->public();
        }

        if (null === $config['reputation']['service']) {
            $services->set(NoRecognitions::class);
            $services->alias(RecognitionsInterface::class, NoRecognitions::class)->public();
        } else {
            if (!class_exists(Reputation::class)) {
                throw new LogicException('phil_qa.reputation.service needs phil/reputation: composer require phil/reputation.');
            }

            $services->set(ReputationRecognitions::class)->args([
                new Reference($config['reputation']['service']),
                array_filter($config['reputation']['kinds'], static fn (?string $kind): bool => null !== $kind),
            ]);
            $services->alias(RecognitionsInterface::class, ReputationRecognitions::class)->public();
        }

        if (null === $config['user_blocks']) {
            $services->set(AllInteractions::class);
            $services->alias(InteractionsInterface::class, AllInteractions::class);
        } else {
            if (!class_exists(UserBlocks::class)) {
                throw new LogicException('phil_qa.user_blocks needs phil/user-blocks: composer require phil/user-blocks.');
            }

            $services->set(UserBlocksInteractions::class)->args([new Reference($config['user_blocks'])]);
            $services->alias(InteractionsInterface::class, UserBlocksInteractions::class);
        }

        if (null === $config['ranker']) {
            $services->set('phil_qa.ranker', Ranker::class);
        } else {
            $services->alias('phil_qa.ranker', $config['ranker']);
        }

        $repository = new Reference(QuestionRepositoryInterface::class);
        $ranker = new Reference('phil_qa.ranker');
        $posts = new Reference(Posts::class);
        $clock = new Reference('phil_qa.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_qa.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Posts::class)->args([$repository, new Reference(QaPolicyInterface::class), new Reference(RecognitionsInterface::class), $ranker, new Reference(InteractionsInterface::class)]);
        $services->set(Questions::class)->args([$posts, $clock, $events])->public();
        $services->set(Answers::class)->args([$posts, $clock, $events, $config['one_answer_per_member']])->public();
        $services->set(Votes::class)->args([$posts, $clock])->public();
        $services->set(QaPages::class)->args([$repository, $ranker, $clock])->public();
        $services->set(QaMaintenance::class)->args([$posts, $clock, $events, $config['reminder_days'], $config['stand_in']])->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(QaPrivacy::class)
                ->args([new Reference(AuthoredPostsInterface::class), $repository, new Reference(QaMaintenance::class)])
                ->tag(self::PRIVACY_EXPORTER_TAG)
                ->tag(self::PRIVACY_ERASER_TAG);
        }
    }
}
