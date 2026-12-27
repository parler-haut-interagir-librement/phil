<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit;

use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Application\Contract\BoardRulesInterface;
use Phil\IdeasBundle\Application\Contract\ConsultationPollsInterface;
use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\IdeaPages;
use Phil\IdeasBundle\Application\Ideas;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Application\Merges;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Infrastructure\Console\MaintainCommand;
use Phil\IdeasBundle\Infrastructure\Defaults\ConfiguredBoardRules;
use Phil\IdeasBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use Phil\IdeasBundle\Infrastructure\Memory\InMemoryIdeaRepository;
use Phil\IdeasBundle\Infrastructure\Policy\OpenIdeasPolicy;
use Phil\IdeasBundle\Integration\Poll\PollBundleConsultations;
use Phil\IdeasBundle\Integration\Privacy\IdeasPrivacy;
use Phil\IdeasBundle\PhilIdeasBundle;
use Phil\IdeasBundle\Tests\Unit\Fixture\FakePolls;
use Phil\IdeasBundle\Tests\Unit\Fixture\Policy;
use Phil\PollBundle\Application\Polls;
use Phil\Ranking\Ranker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilIdeasBundle::class)]
final class PhilIdeasBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_ideas.enabled'));
    }

    public function testADisabledBundleRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_ideas.enabled'));
        self::assertFalse($container->has(Ideas::class));
        self::assertFalse($container->has(IdeaRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_ideas', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineIdeaRepository::class, (string) $container->getAlias(IdeaRepositoryInterface::class));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame('doctrine.orm.default_entity_manager', $this->reference($container->getDefinition(DoctrineIdeaRepository::class)->getArgument(0)));
        self::assertSame(OpenIdeasPolicy::class, (string) $container->getAlias(IdeasPolicyInterface::class));
        self::assertSame([[], []], $container->getDefinition(OpenIdeasPolicy::class)->getArguments());
        self::assertSame(ConfiguredBoardRules::class, (string) $container->getAlias(BoardRulesInterface::class));
        self::assertSame([null, null, []], $container->getDefinition(ConfiguredBoardRules::class)->getArguments());
        self::assertSame(Ranker::class, $container->getDefinition('phil_ideas.ranker')->getClass());
        self::assertSame([IdeaRepositoryInterface::class, IdeasPolicyInterface::class, BoardRulesInterface::class, 'phil_ideas.ranker'], array_map($this->reference(...), $container->getDefinition(IdeaBox::class)->getArguments()));
        self::assertSame('deleted-member', $container->getDefinition(IdeasMaintenance::class)->getArgument(3));
        self::assertFalse($container->has(Consultations::class));
        self::assertFalse($container->has(ConsultationPollsInterface::class));

        foreach ([IdeaRepositoryInterface::class, IdeasPolicyInterface::class, BoardRulesInterface::class] as $alias) {
            self::assertTrue($container->getAlias($alias)->isPublic(), $alias);
        }

        foreach ([Ideas::class, Supports::class, Statuses::class, Merges::class, IdeaPages::class, IdeasMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }

        foreach ([Ideas::class, Supports::class, Statuses::class, Merges::class] as $service) {
            self::assertSame([IdeaBox::class, 'phil_ideas.clock', 'event_dispatcher'], array_map($this->reference(...), $container->getDefinition($service)->getArguments()), $service);
        }

        self::assertSame([IdeaBox::class], array_map($this->reference(...), $container->getDefinition(IdeaPages::class)->getArguments()));
        $events = $container->getDefinition(Ideas::class)->getArgument(2);
        self::assertInstanceOf(Reference::class, $events);
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $events->getInvalidBehavior());

        $command = $container->getDefinition(MaintainCommand::class);
        self::assertSame(IdeasMaintenance::class, $this->reference($command->getArgument(0)));
        self::assertNull($command->getArgument(1));
        self::assertSame([['command' => 'phil:ideas:maintain', 'description' => MaintainCommand::DESCRIPTION]], $command->getTag('console.command'));

        $eraser = $container->getDefinition(IdeasPrivacy::class);
        self::assertSame([IdeasMaintenance::class], array_map($this->reference(...), $eraser->getArguments()));
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $eraser->getTags());
    }

    public function testEveryOptionSet(): void
    {
        $container = $this->load([[
            'store' => 'doctrine',
            'entity_manager' => 'ideas',
            'moderators' => ['admin'],
            'board_moderators' => ['product' => ['lead']],
            'ranker' => 'app.ranker',
            'support_budget' => 10,
            'response_threshold' => 100,
            'boards' => ['course' => ['support_budget' => 3], 'free' => ['response_threshold' => 5]],
            'consultations' => ['enabled' => true, 'member_kind' => 'member'],
            'stand_in' => 'ghost',
        ]]);

        self::assertSame('doctrine.orm.ideas_entity_manager', $this->reference($container->getDefinition(DoctrineIdeaRepository::class)->getArgument(0)));
        self::assertSame([['admin'], ['product' => ['lead']]], $container->getDefinition(OpenIdeasPolicy::class)->getArguments());
        self::assertSame('app.ranker', (string) $container->getAlias('phil_ideas.ranker'));
        self::assertSame([10, 100, ['course' => ['support_budget' => 3], 'free' => ['response_threshold' => 5]]], $container->getDefinition(ConfiguredBoardRules::class)->getArguments());
        self::assertSame('ghost', $container->getDefinition(IdeasMaintenance::class)->getArgument(3));
        self::assertSame(PollBundleConsultations::class, (string) $container->getAlias(ConsultationPollsInterface::class));
        self::assertTrue($container->getAlias(ConsultationPollsInterface::class)->isPublic());
        self::assertSame(Polls::class, $this->reference($container->getDefinition(PollBundleConsultations::class)->getArgument(0)));
        self::assertSame('member', $container->getDefinition(PollBundleConsultations::class)->getArgument(1));
        self::assertTrue($container->getDefinition(Consultations::class)->isPublic());
        self::assertSame([IdeaBox::class, ConsultationPollsInterface::class, 'phil_ideas.clock', 'event_dispatcher'], array_map($this->reference(...), $container->getDefinition(Consultations::class)->getArguments()));
        self::assertSame(Consultations::class, $this->reference($container->getDefinition(MaintainCommand::class)->getArgument(1)));
    }

    public function testServicesOfTheApplication(): void
    {
        $container = $this->load([['policy' => 'app.policy', 'board_rules' => 'app.rules', 'consultations' => ['service' => 'app.polls']]]);

        self::assertSame('app.policy', (string) $container->getAlias(IdeasPolicyInterface::class));
        self::assertSame('app.rules', (string) $container->getAlias(BoardRulesInterface::class));
        self::assertSame('app.polls', (string) $container->getAlias(ConsultationPollsInterface::class));
        self::assertTrue($container->getAlias(IdeasPolicyInterface::class)->isPublic());
        self::assertTrue($container->getAlias(BoardRulesInterface::class)->isPublic());
        self::assertTrue($container->getAlias(ConsultationPollsInterface::class)->isPublic());
        self::assertFalse($container->has(OpenIdeasPolicy::class));
        self::assertFalse($container->has(ConfiguredBoardRules::class));
        self::assertFalse($container->has(PollBundleConsultations::class));
        self::assertTrue($container->has(Consultations::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'unknown store' => [['store' => 'redis']];
        yield 'empty entity manager' => [['entity_manager' => '']];
        yield 'empty moderator' => [['moderators' => ['']]];
        yield 'empty board moderator' => [['board_moderators' => ['product' => ['']]]];
        yield 'no budget' => [['support_budget' => 0]];
        yield 'too large a budget' => [['support_budget' => 1001]];
        yield 'no threshold' => [['response_threshold' => 0]];
        yield 'too large a threshold' => [['response_threshold' => 1_000_001]];
        yield 'no board budget' => [['boards' => ['product' => ['support_budget' => 0]]]];
        yield 'too large a board budget' => [['boards' => ['product' => ['support_budget' => 1001]]]];
        yield 'no board threshold' => [['boards' => ['product' => ['response_threshold' => 0]]]];
        yield 'too large a board threshold' => [['boards' => ['product' => ['response_threshold' => 1_000_001]]]];
        yield 'empty member kind' => [['consultations' => ['member_kind' => '']]];
        yield 'empty stand-in' => [['stand_in' => '']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAnInvalidConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheLimitsAreAccepted(): void
    {
        $container = $this->load([['support_budget' => 1000, 'response_threshold' => 1_000_000, 'boards' => ['a' => ['support_budget' => 1, 'response_threshold' => 1]]]]);

        self::assertSame([1000, 1_000_000, ['a' => ['support_budget' => 1, 'response_threshold' => 1]]], $container->getDefinition(ConfiguredBoardRules::class)->getArguments());
        self::assertSame([1, 1, []], $this->load([['support_budget' => 1, 'response_threshold' => 1]])->getDefinition(ConfiguredBoardRules::class)->getArguments());
    }

    public function testTheServicesWorkTogetherOverTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory', 'moderators' => ['mod'], 'support_budget' => 1, 'consultations' => ['service' => FakePolls::class]]]);
        $container->register(FakePolls::class, FakePolls::class);
        self::assertSame(InMemoryIdeaRepository::class, (string) $container->getAlias(IdeaRepositoryInterface::class));
        self::assertFalse($container->has(DoctrineIdeaRepository::class));
        self::assertFalse($container->has(BinaryKeysListener::class));
        $container->compile(true);

        $ideas = $container->get(Ideas::class);
        self::assertInstanceOf(Ideas::class, $ideas);
        $idea = $ideas->submit('ana', 'product', 'A dark theme for the editor', 'Text.');
        $other = $ideas->submit('ana', 'product', 'Keyboard shortcuts everywhere', 'Text.');
        $supports = $container->get(Supports::class);
        self::assertInstanceOf(Supports::class, $supports);
        self::assertSame(1, $supports->support('bob', $idea->id())->supports());
        self::assertSame(0, $supports->remaining('bob', 'product'));
        $statuses = $container->get(Statuses::class);
        self::assertInstanceOf(Statuses::class, $statuses);
        self::assertSame(IdeaStatus::Planned, $statuses->change('mod', $idea->id(), IdeaStatus::Planned)->status());
        $pages = $container->get(IdeaPages::class);
        self::assertInstanceOf(IdeaPages::class, $pages);
        self::assertCount(1, $pages->roadmap('product'));
        $consultations = $container->get(Consultations::class);
        self::assertInstanceOf(Consultations::class, $consultations);
        self::assertTrue($consultations->open('mod', 'product', 'Which?', [$idea->id(), $other->id()])->isOpen());
        $merges = $container->get(Merges::class);
        self::assertInstanceOf(Merges::class, $merges);
        $maintenance = $container->get(IdeasMaintenance::class);
        self::assertInstanceOf(IdeasMaintenance::class, $maintenance);
        self::assertGreaterThan(0, $maintenance->forgetMember('ana'));
    }

    public function testThePolicyOfTheApplicationIsUsed(): void
    {
        $container = $this->load([['store' => 'memory', 'policy' => Policy::class]]);
        $container->register(Policy::class, Policy::class);
        $container->compile(true);

        $ideas = $container->get(Ideas::class);
        self::assertInstanceOf(Ideas::class, $ideas);
        $idea = $ideas->submit('ana', 'product', 'A dark theme for the editor', 'Text.');
        $statuses = $container->get(Statuses::class);
        self::assertInstanceOf(Statuses::class, $statuses);
        self::assertSame(IdeaStatus::Planned, $statuses->change('lead', $idea->id(), IdeaStatus::Planned)->status());
    }

    public function testTheEntitiesAreMappedWhenDoctrineIsThere(): void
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

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        $config = $container->getExtensionConfig('doctrine');
        self::assertCount(1, $config);
        self::assertSame(['orm' => ['mappings' => ['PhilIdeasBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname((string) new ReflectionClass(PhilIdeasBundle::class)->getFileName()).'/Domain/Model',
            'prefix' => 'Phil\IdeasBundle\Domain\Model',
        ]]]], $config[0]);
    }

    public function testNoMappingWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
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
        $extension = new PhilIdeasBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $argument): string
    {
        self::assertInstanceOf(Reference::class, $argument);

        return (string) $argument;
    }
}
