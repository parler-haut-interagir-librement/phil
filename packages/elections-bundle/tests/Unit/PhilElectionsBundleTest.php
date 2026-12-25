<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit;

use Phil\ElectionsBundle\Application\Ballots;
use Phil\ElectionsBundle\Application\Candidacies;
use Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Application\ElectionMaintenance;
use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Console\AdvanceCommand;
use Phil\ElectionsBundle\Infrastructure\Doctrine\DbalElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Doctrine\ElectionSchemaListener;
use Phil\ElectionsBundle\Infrastructure\Memory\InMemoryElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Policy\ConfiguredElectionPolicy;
use Phil\ElectionsBundle\Infrastructure\Poll\ElectionPollPolicy;
use Phil\ElectionsBundle\Infrastructure\Privacy\ElectionsPrivacy;
use Phil\ElectionsBundle\PhilElectionsBundle;
use Phil\PollBundle\Application\Contract\PollPolicy;
use Phil\PollBundle\Application\Polls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilElectionsBundle::class)]
final class PhilElectionsBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_elections.enabled'));
    }

    public function testADisabledBundleRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_elections.enabled'));
        self::assertFalse($container->has(Elections::class));
        self::assertFalse($container->has(ElectionRepository::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_elections', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalElectionRepository::class, (string) $container->getAlias(ElectionRepository::class));
        self::assertSame(['doctrine.dbal.default_connection'], array_map($this->reference(...), $container->getDefinition(DbalElectionRepository::class)->getArguments()));
        self::assertSame(['doctrine.dbal.default_connection'], array_map($this->reference(...), $container->getDefinition(ElectionSchemaListener::class)->getArguments()));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(ElectionSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(ConfiguredElectionPolicy::class, (string) $container->getAlias(ElectionPolicyInterface::class));
        self::assertSame([[], [], []], $container->getDefinition(ConfiguredElectionPolicy::class)->getArguments());

        $desk = $container->getDefinition(ElectionDesk::class)->getArguments();
        self::assertSame([ElectionRepository::class, ElectionPolicyInterface::class], array_map($this->reference(...), \array_slice($desk, 0, 2)));
        self::assertSame('member', $desk[2]);

        self::assertSame([ElectionDesk::class, Polls::class, 'phil_elections.clock', 'event_dispatcher'], array_map($this->reference(...), $container->getDefinition(Elections::class)->getArguments()));
        self::assertSame([ElectionDesk::class, Polls::class, 'phil_elections.clock', 'phil_elections.randomizer', 'event_dispatcher'], array_map($this->reference(...), $container->getDefinition(ElectionCycle::class)->getArguments()));
        self::assertSame([ElectionDesk::class, Polls::class], array_map($this->reference(...), $container->getDefinition(Ballots::class)->getArguments()));
        self::assertSame([ElectionDesk::class, Polls::class], array_map($this->reference(...), $container->getDefinition(ElectionPages::class)->getArguments()));

        $candidacies = $container->getDefinition(Candidacies::class)->getArguments();
        self::assertSame([ElectionDesk::class, 'phil_elections.clock'], array_map($this->reference(...), \array_slice($candidacies, 0, 2)));
        self::assertSame(100, $candidacies[2]);
        self::assertSame('event_dispatcher', $this->reference($candidacies[3]));

        $maintenance = $container->getDefinition(ElectionMaintenance::class)->getArguments();
        self::assertSame(ElectionDesk::class, $this->reference($maintenance[0]));
        self::assertSame(['deleted-member', 'Former member'], \array_slice($maintenance, 1));

        foreach ([Elections::class, ElectionCycle::class, Candidacies::class] as $service) {
            $events = array_last($container->getDefinition($service)->getArguments());
            self::assertInstanceOf(Reference::class, $events);
            self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $events->getInvalidBehavior());
        }

        foreach ([Elections::class, ElectionCycle::class, Candidacies::class, Ballots::class, ElectionPages::class, ElectionMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic());
        }

        foreach ([ElectionRepository::class, ElectionPolicyInterface::class] as $alias) {
            self::assertTrue($container->getAlias($alias)->isPublic());
        }

        self::assertFalse($container->getDefinition(ElectionDesk::class)->isPublic());
        self::assertSame(Clock::class, $container->getDefinition('phil_elections.clock')->getClass());
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_elections.clock')->getFactory());
        self::assertSame(Randomizer::class, $container->getDefinition('phil_elections.randomizer')->getClass());
        self::assertSame([], $container->getDefinition('phil_elections.randomizer')->getArguments());

        $command = $container->getDefinition(AdvanceCommand::class);
        self::assertSame([ElectionCycle::class], array_map($this->reference(...), $command->getArguments()));
        self::assertSame([['command' => 'phil:elections:advance', 'description' => 'Moves the elections whose next phase is due along their schedule']], $command->getTag('console.command'));
        self::assertFalse($command->isPublic());

        $decorator = $container->getDefinition(ElectionPollPolicy::class);
        self::assertSame([PollPolicy::class, null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE], $decorator->getDecoratedService());
        self::assertSame(['.inner', ElectionDesk::class], array_map($this->reference(...), $decorator->getArguments()));
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(ElectionsPrivacy::class);

        self::assertEquals([new Reference(ElectionMaintenance::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testTheMemoryStoreAndAnotherConnection(): void
    {
        $memory = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryElectionRepository::class, (string) $memory->getAlias(ElectionRepository::class));
        self::assertSame([['method' => 'reset']], $memory->getDefinition(InMemoryElectionRepository::class)->getTag('kernel.reset'));
        self::assertFalse($memory->has(ElectionSchemaListener::class));
        self::assertFalse($memory->has(DbalElectionRepository::class));

        $other = $this->load([['connection' => 'votes']]);

        self::assertSame(['doctrine.dbal.votes_connection'], array_map($this->reference(...), $other->getDefinition(DbalElectionRepository::class)->getArguments()));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'votes']], $other->getDefinition(ElectionSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheMembersOfTheConfiguredPolicy(): void
    {
        $container = $this->load([['managers' => ['boss'], 'scope_managers' => ['forum' => ['mod']], 'scrutineers' => ['judge']]]);

        self::assertSame([['boss'], ['forum' => ['mod']], ['judge']], $container->getDefinition(ConfiguredElectionPolicy::class)->getArguments());
    }

    public function testAPolicyService(): void
    {
        $container = $this->load([['policy' => 'app.election_policy']]);

        self::assertSame('app.election_policy', (string) $container->getAlias(ElectionPolicyInterface::class));
        self::assertFalse($container->has(ConfiguredElectionPolicy::class));
    }

    public function testTheOtherOptions(): void
    {
        $container = $this->load([['member_kind' => 'user', 'max_candidacies' => 12, 'decorate_poll_policy' => false, 'stand_in' => 'ghost', 'stand_in_name' => 'A ghost']]);

        self::assertSame('user', $container->getDefinition(ElectionDesk::class)->getArgument(2));
        self::assertSame(12, $container->getDefinition(Candidacies::class)->getArgument(2));
        self::assertFalse($container->has(ElectionPollPolicy::class));
        self::assertSame(['ghost', 'A ghost'], \array_slice($container->getDefinition(ElectionMaintenance::class)->getArguments(), 1));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis']];
        yield 'an empty connection' => [['connection' => '']];
        yield 'an empty member kind' => [['member_kind' => '']];
        yield 'one candidacy' => [['max_candidacies' => 1]];
        yield 'too many candidacies' => [['max_candidacies' => 101]];
        yield 'an empty stand-in' => [['stand_in' => '']];
        yield 'an empty stand-in name' => [['stand_in_name' => '']];
        yield 'an empty manager' => [['managers' => ['']]];
        yield 'an empty scrutineer' => [['scrutineers' => ['']]];
        yield 'an empty scope manager' => [['scope_managers' => ['forum' => ['']]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([$config]);
    }

    public function testTheBoundsOfTheCandidacies(): void
    {
        self::assertSame(2, $this->load([['max_candidacies' => 2]])->getDefinition(Candidacies::class)->getArgument(2));
        self::assertSame(100, $this->load([['max_candidacies' => 100]])->getDefinition(Candidacies::class)->getArgument(2));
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
        $extension = new PhilElectionsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $value): string
    {
        self::assertInstanceOf(Reference::class, $value);

        return (string) $value;
    }

    public function testTheDoctrineStoreNamed(): void
    {
        self::assertSame(DbalElectionRepository::class, (string) $this->load([['store' => 'doctrine']])->getAlias(ElectionRepository::class));
    }
}
