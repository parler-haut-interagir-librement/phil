<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit;

use Override;
use Phil\Milestones\Exception\InvalidMilestone;
use Phil\MilestonesBundle\Application\ConfiguredGoalCatalog;
use Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface;
use Phil\MilestonesBundle\Application\Message\CountTowardGoal;
use Phil\MilestonesBundle\Application\Message\CountTowardGoalHandler;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface;
use Phil\MilestonesBundle\Infrastructure\Console\AdvanceGoalsCommand;
use Phil\MilestonesBundle\Infrastructure\Console\CloseGoalCommand;
use Phil\MilestonesBundle\Infrastructure\Console\SetCounterCommand;
use Phil\MilestonesBundle\Infrastructure\Console\ShowGoalCommand;
use Phil\MilestonesBundle\Infrastructure\Console\UnlockMilestoneCommand;
use Phil\MilestonesBundle\Infrastructure\Doctrine\DoctrineGoalStateRepository;
use Phil\MilestonesBundle\Infrastructure\EventListener\GoalCounter;
use Phil\MilestonesBundle\Integration\Twig\MilestonesExtension;
use Phil\MilestonesBundle\PhilMilestonesBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilMilestonesBundle::class)]
final class PhilMilestonesBundleTest extends TestCase
{
    /**
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed>
     */
    private function goal(array $more = []): array
    {
        return ['counter' => 'people', 'milestones' => [['id' => 'ten', 'threshold' => 10, 'label' => 'Ten']], ...$more];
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

    /**
     * @return array<string, array<string, mixed>>
     */
    private function catalogue(ContainerBuilder $container): array
    {
        $goals = $container->getDefinition(ConfiguredGoalCatalog::class)->getArgument(0);
        self::assertIsArray($goals);

        /** @var array<string, array<string, mixed>> $goals */
        return $goals;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilMilestonesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_milestones', $this->extension()->getAlias());
    }

    public function testTheServicesAreRegisteredWithoutAGoal(): void
    {
        $container = $this->load([]);

        self::assertSame([[]], $container->getDefinition(ConfiguredGoalCatalog::class)->getArguments());
        self::assertSame(ConfiguredGoalCatalog::class, (string) $container->getAlias(GoalCatalogInterface::class));
        self::assertTrue($container->getAlias(GoalCatalogInterface::class)->isPublic());
        self::assertSame(DoctrineGoalStateRepository::class, (string) $container->getAlias(GoalStateRepositoryInterface::class));
        self::assertTrue($container->getAlias(GoalStateRepositoryInterface::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), new Reference('clock')], $container->getDefinition(DoctrineGoalStateRepository::class)->getArguments());

        $milestones = $container->getDefinition(Milestones::class);
        self::assertTrue($milestones->isPublic());
        self::assertEquals([
            new Reference(GoalCatalogInterface::class),
            new Reference(GoalStateRepositoryInterface::class),
            new Reference('clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $milestones->getArguments());

        foreach ([AdvanceGoalsCommand::class, CloseGoalCommand::class, SetCounterCommand::class, ShowGoalCommand::class, UnlockMilestoneCommand::class] as $command) {
            self::assertTrue($container->getDefinition($command)->hasTag('console.command'), $command);
            self::assertEquals([new Reference(Milestones::class)], $container->getDefinition($command)->getArguments());
        }

        self::assertFalse($container->hasDefinition(GoalCounter::class));
        self::assertSame([['handles' => CountTowardGoal::class]], $container->getDefinition(CountTowardGoalHandler::class)->getTag('messenger.message_handler'));
        self::assertEquals([new Reference(Milestones::class)], $container->getDefinition(CountTowardGoalHandler::class)->getArguments());
        self::assertTrue($container->getDefinition(MilestonesExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(MilestonesExtension::class)->hasTag('twig.runtime'));
        self::assertEquals([new Reference(Milestones::class)], $container->getDefinition(MilestonesExtension::class)->getArguments());
    }

    public function testTheGoalsReachTheCatalogueWithTheirDefaults(): void
    {
        $container = $this->load([['goals' => ['members' => $this->goal()]]]);

        self::assertSame([['members' => [
            'counter' => 'people',
            'milestones' => [['id' => 'ten', 'threshold' => 10, 'label' => 'Ten', 'unlock' => 'automatic', 'visibility' => 'published', 'reward_term' => 'kept']],
            'start' => null,
            'timezone' => 'UTC',
        ]]], $container->getDefinition(ConfiguredGoalCatalog::class)->getArguments());
    }

    public function testTheEnumeratedSettingsOfAMilestoneAreTakenAsWritten(): void
    {
        $milestone = ['id' => 'ten', 'threshold' => 1, 'unlock' => 'by_administration', 'visibility' => 'hidden', 'reward_term' => 'until_close'];
        $container = $this->load([['goals' => ['big-goal' => $this->goal(['counter' => 'entered', 'milestones' => [$milestone]])]]]);

        self::assertSame(['big-goal'], array_keys($this->catalogue($container)));
        self::assertSame([$milestone + ['label' => null]], $this->catalogue($container)['big-goal']['milestones']);
    }

    public function testAMilestoneThresholdIsOneOrMore(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['goals' => ['members' => $this->goal(['milestones' => [['id' => 'zero', 'threshold' => 0]]])]]]);
    }

    public function testTheEventsWiredToTheGoalsAreListenedTo(): void
    {
        $container = $this->load([['goals' => [
            'members' => $this->goal(['count' => [['event' => '\\'.stdClass::class], ['event' => self::class, 'by' => -2]]]),
            'guests' => $this->goal(['count' => [['event' => stdClass::class, 'by' => 3]]]),
        ]]]);

        $counter = $container->getDefinition(GoalCounter::class);
        self::assertEquals(new Reference(Milestones::class), $counter->getArgument(0));
        self::assertSame([
            stdClass::class => [['goal' => 'members', 'by' => 1], ['goal' => 'guests', 'by' => 3]],
            self::class => [['goal' => 'members', 'by' => -2]],
        ], $counter->getArgument(1));
        self::assertSame([['event' => stdClass::class], ['event' => self::class]], $counter->getTag('kernel.event_listener'));
        self::assertSame(['counter', 'milestones', 'start', 'timezone'], array_keys($this->catalogue($container)['members']));
    }

    public function testAGoalThatCountsDaysTakesNoEvent(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIs('The goal "days" counts days: no event counts toward it.');

        $this->load([['goals' => ['days' => ['counter' => 'day', 'start' => '2026-12-01', 'milestones' => [['id' => 'two', 'threshold' => 2]], 'count' => [['event' => stdClass::class]]]]]]);
    }

    public function testAGoalThatCountsDaysLoadsWithItsStart(): void
    {
        $container = $this->load([['goals' => ['days' => ['counter' => 'day', 'start' => '2026-12-01', 'timezone' => 'America/Toronto', 'milestones' => [['id' => 'two', 'threshold' => 2]]]]]]);

        self::assertSame(['counter' => 'day', 'start' => '2026-12-01', 'timezone' => 'America/Toronto', 'milestones' => [
            ['id' => 'two', 'threshold' => 2, 'unlock' => 'automatic', 'visibility' => 'published', 'reward_term' => 'kept', 'label' => null],
        ]], $this->catalogue($container)['days']);
    }

    public function testAGoalDefinedWrongFailsTheBuild(): void
    {
        $this->expectException(InvalidMilestone::class);

        $this->load([['goals' => ['members' => ['counter' => 'people', 'milestones' => [['id' => 'Not An Id', 'threshold' => 10]]]]]]);
    }

    public function testAGoalHoldsAMilestoneAtLeast(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['goals' => ['members' => ['counter' => 'people', 'milestones' => []]]]]);
    }

    public function testAWiredEventCountsAtMostAThousandMillion(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['goals' => ['members' => $this->goal(['count' => [['event' => stdClass::class, 'by' => PhilMilestonesBundle::MAX_BY + 1]]])]]]);
    }

    public function testAWiredEventTakesAwayAtMostAThousandMillion(): void
    {
        $container = $this->load([['goals' => ['members' => $this->goal(['count' => [['event' => stdClass::class, 'by' => -PhilMilestonesBundle::MAX_BY]]])]]]);

        self::assertSame([stdClass::class => [['goal' => 'members', 'by' => -PhilMilestonesBundle::MAX_BY]]], $container->getDefinition(GoalCounter::class)->getArgument(1));

        $this->expectException(InvalidConfigurationException::class);

        $this->load([['goals' => ['members' => $this->goal(['count' => [['event' => stdClass::class, 'by' => -PhilMilestonesBundle::MAX_BY - 1]]])]]]);
    }

    public function testTheMappingIsAddedToDoctrineWhenItIsThere(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('doctrine'));

        $container->registerExtension(new class extends Extension {
            #[Override]
            public function getAlias(): string
            {
                return 'doctrine';
            }

            #[Override]
            public function load(array $configs, ContainerBuilder $container): void
            {
            }
        });
        $extension->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilMilestonesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\MilestonesBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }
}
