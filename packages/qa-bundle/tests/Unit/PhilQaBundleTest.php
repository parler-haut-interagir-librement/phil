<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit;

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
use Phil\QaBundle\Domain\Exception\AnswerRefused;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository;
use Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy;
use Phil\QaBundle\Infrastructure\Recognition\NoRecognitions;
use Phil\QaBundle\Integration\Privacy\QaPrivacy;
use Phil\QaBundle\Integration\Reputation\ReputationRecognitions;
use Phil\QaBundle\Integration\UserBlocks\UserBlocksInteractions;
use Phil\QaBundle\PhilQaBundle;
use Phil\QaBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\QaBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\QaBundle\Tests\Unit\Fixture\SectionPolicy;
use Phil\Ranking\Ranker;
use Phil\Reputation\InMemoryReputationStore;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilQaBundle::class)]
final class PhilQaBundleTest extends TestCase
{
    use AssertsThrown;

    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_qa.enabled'));
        self::assertTrue($container->hasDefinition(Questions::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_qa.enabled'));
        self::assertFalse($container->hasDefinition(Questions::class));
        self::assertFalse($container->hasAlias(QuestionRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_qa', $this->extension()->getAlias());
    }

    public function testDoctrineByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineQuestionRepository::class, (string) $container->getAlias(QuestionRepositoryInterface::class));
        self::assertTrue($container->getAlias(QuestionRepositoryInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $container->getDefinition(DoctrineQuestionRepository::class)->getArguments());
        self::assertFalse($container->hasDefinition(InMemoryQuestionRepository::class));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
    }

    public function testAnotherEntityManager(): void
    {
        $container = $this->load([['store' => 'doctrine', 'entity_manager' => 'community']]);

        self::assertEquals([new Reference('doctrine.orm.community_entity_manager')], $container->getDefinition(DoctrineQuestionRepository::class)->getArguments());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(OpenQaPolicy::class, (string) $container->getAlias(QaPolicyInterface::class));
        self::assertTrue($container->getAlias(QaPolicyInterface::class)->isPublic());
        self::assertSame([[]], $container->getDefinition(OpenQaPolicy::class)->getArguments());
        self::assertSame(NoRecognitions::class, (string) $container->getAlias(RecognitionsInterface::class));
        self::assertTrue($container->getAlias(RecognitionsInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(ReputationRecognitions::class));
        self::assertSame(Ranker::class, $container->getDefinition('phil_qa.ranker')->getClass());
        self::assertSame([true], \array_slice($container->getDefinition(Answers::class)->getArguments(), 3));
        self::assertSame([null, 'deleted-member'], \array_slice($container->getDefinition(QaMaintenance::class)->getArguments(), 3));
    }

    public function testTheModeratorsOfTheOpenPolicy(): void
    {
        $container = $this->load([['moderators' => ['mod', 'admin']]]);

        self::assertSame([['mod', 'admin']], $container->getDefinition(OpenQaPolicy::class)->getArguments());
    }

    public function testThePolicyAndTheRankerOfTheApplication(): void
    {
        $container = $this->load([['policy' => 'app.qa_policy', 'ranker' => 'app.ranker', 'one_answer_per_member' => false, 'reminder_days' => 7, 'stand_in' => 'ghost']]);

        self::assertSame('app.qa_policy', (string) $container->getAlias(QaPolicyInterface::class));
        self::assertTrue($container->getAlias(QaPolicyInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(OpenQaPolicy::class));
        self::assertSame('app.ranker', (string) $container->getAlias('phil_qa.ranker'));
        self::assertSame([false], \array_slice($container->getDefinition(Answers::class)->getArguments(), 3));
        self::assertSame([7, 'ghost'], \array_slice($container->getDefinition(QaMaintenance::class)->getArguments(), 3));
    }

    public function testTheReputation(): void
    {
        $container = $this->load([['reputation' => ['service' => 'app.reputation', 'kinds' => ['question_upvoted' => null, 'answer_accepted' => 'solved']]]]);

        self::assertSame(ReputationRecognitions::class, (string) $container->getAlias(RecognitionsInterface::class));
        self::assertTrue($container->getAlias(RecognitionsInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(NoRecognitions::class));
        self::assertEquals(
            [new Reference('app.reputation'), ['answer_upvoted' => 'helpful', 'answer_accepted' => 'solved']],
            $container->getDefinition(ReputationRecognitions::class)->getArguments(),
        );
    }

    public function testTheBlocksAreThoseOfTheServiceNamedOrNone(): void
    {
        $container = $this->load([]);
        self::assertSame(AllInteractions::class, (string) $container->getAlias(InteractionsInterface::class));
        self::assertTrue($container->hasDefinition(AllInteractions::class));

        $container = $this->load([['user_blocks' => 'app.user_blocks']]);
        self::assertSame(UserBlocksInteractions::class, (string) $container->getAlias(InteractionsInterface::class));
        self::assertEquals([new Reference('app.user_blocks')], $container->getDefinition(UserBlocksInteractions::class)->getArguments());
        self::assertFalse($container->hasDefinition(AllInteractions::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'store' => [['store' => 'redis']];
        yield 'entity manager' => [['entity_manager' => '']];
        yield 'kind' => [['reputation' => ['kinds' => ['answer_upvoted' => 'Helpful']]]];
        yield 'kind not a string' => [['reputation' => ['kinds' => ['answer_upvoted' => 12]]]];
        yield 'unknown reason' => [['reputation' => ['kinds' => ['edited' => 'helpful']]]];
        yield 'no reminder' => [['reminder_days' => 0]];
        yield 'reminder too late' => [['reminder_days' => 366]];
        yield 'stand-in' => [['stand_in' => '']];
        yield 'moderator' => [['moderators' => ['']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheLongestDelayAndAKindWithDigits(): void
    {
        $container = $this->load([['reminder_days' => 365, 'reputation' => ['service' => 'r', 'kinds' => ['answer_upvoted' => 'k1_b']]]]);

        self::assertSame(365, $container->getDefinition(QaMaintenance::class)->getArgument(3));
    }

    public function testTheServices(): void
    {
        $container = $this->load([]);
        $posts = new Reference(Posts::class);
        $clock = new Reference('phil_qa.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        foreach ([Questions::class, Answers::class, Votes::class, QaPages::class, QaMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }

        self::assertFalse($container->getDefinition(Posts::class)->isPublic());
        self::assertEquals([new Reference(QuestionRepositoryInterface::class), new Reference(QaPolicyInterface::class), new Reference(RecognitionsInterface::class), new Reference('phil_qa.ranker'), new Reference(InteractionsInterface::class)], $container->getDefinition(Posts::class)->getArguments());
        self::assertEquals([$posts, $clock, $events], $container->getDefinition(Questions::class)->getArguments());
        self::assertEquals([$posts, $clock, $events, true], $container->getDefinition(Answers::class)->getArguments());
        self::assertEquals([$posts, $clock], $container->getDefinition(Votes::class)->getArguments());
        self::assertEquals([new Reference(QuestionRepositoryInterface::class), new Reference('phil_qa.ranker'), $clock], $container->getDefinition(QaPages::class)->getArguments());
        self::assertEquals([$posts, $clock, $events, null, 'deleted-member'], $container->getDefinition(QaMaintenance::class)->getArguments());
    }

    public function testThePostsAreInTheRequestsOfPrivacyBundle(): void
    {
        $container = $this->load([]);
        $definition = $container->getDefinition(QaPrivacy::class);

        self::assertEquals([new Reference(AuthoredPostsInterface::class), new Reference(QuestionRepositoryInterface::class), new Reference(QaMaintenance::class)], $definition->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $definition->getTags());
        self::assertSame(DoctrineQuestionRepository::class, (string) $container->getAlias(AuthoredPostsInterface::class));
        self::assertSame(InMemoryQuestionRepository::class, (string) $this->load([['store' => 'memory']])->getAlias(AuthoredPostsInterface::class));
    }

    public function testTheServicesWorkOverMemory(): void
    {
        $container = $this->load([['store' => 'memory', 'policy' => 'app.policy', 'reputation' => ['service' => 'app.reputation'], 'one_answer_per_member' => true]]);
        $reputation = new Reputation(ReputationRules::default(), new InMemoryReputationStore(), new MockClock());
        $container->register('app.policy', SectionPolicy::class);
        $container->set('app.reputation', $reputation);
        $container->register('event_dispatcher')->setSynthetic(true)->setPublic(true);
        $container->compile(true);
        $container->set('event_dispatcher', $events = new RecordingDispatcher());

        self::assertInstanceOf(InMemoryQuestionRepository::class, $container->get(QuestionRepositoryInterface::class));
        self::assertFalse($container->has(BinaryKeysListener::class));
        $questions = $container->get(Questions::class);
        $answers = $container->get(Answers::class);
        $votes = $container->get(Votes::class);
        self::assertInstanceOf(Questions::class, $questions);
        self::assertInstanceOf(Answers::class, $answers);
        self::assertInstanceOf(Votes::class, $votes);
        self::assertInstanceOf(QaPages::class, $container->get(QaPages::class));
        self::assertInstanceOf(QaMaintenance::class, $container->get(QaMaintenance::class));

        $question = $questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.');
        $answer = $answers->answer($question->id(), 'bob', 'From the bottom.');
        $before = $reputation->pointsOf('bob');
        $votes->vote($answer->id(), 'cy');

        self::assertSame($before + 10, $reputation->pointsOf('bob'));
        self::assertCount(2, $events->all());
        self::assertThrown(AnswerRefused::class, 'answered the question already', static fn (): Answer => $answers->answer($question->id(), 'bob', 'Again.'));
    }

    public function testTheEventsAreOptional(): void
    {
        $container = $this->load([['store' => 'memory']]);
        $container->compile(true);

        $questions = $container->get(Questions::class);
        self::assertInstanceOf(Questions::class, $questions);
        self::assertSame('ana', $questions->ask('ana', 'course-1', 'How do I read a stack trace?', 'Body.')->author());
    }

    public function testTheMappingIsPrependedForDoctrine(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });
        $extension = new PhilQaBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilQaBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\QaBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testNothingIsPrependedWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = new PhilQaBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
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
        $extension = new PhilQaBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    public function testAReminderAfterOneDay(): void
    {
        $container = $this->load([['reminder_days' => 1]]);

        self::assertSame(1, $container->getDefinition(QaMaintenance::class)->getArgument(3));
    }
}
