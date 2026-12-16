<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Integration;

use DateTimeImmutable;
use Override;
use Phil\ElectionsBundle\Application\Ballots;
use Phil\ElectionsBundle\Application\Candidacies;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;
use Phil\ElectionsBundle\Infrastructure\Poll\ElectionPollPolicy;
use Phil\ElectionsBundle\PhilElectionsBundle;
use Phil\PollBundle\Application\Contract\PollPolicy;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\PhilPollBundle;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;

/**
 * The two bundles in one container, their stores in memory: the policy of the poll bundle decorated, and an election
 * run from its announcement through its primary to its result.
 */
#[CoversNothing]
final class ElectionsInAContainerTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
    }

    public function testAnElectionRunsThroughTheTwoBundles(): void
    {
        $clock = new MockClock('2026-12-04 10:00:00 UTC');
        Clock::set($clock);
        $container = new ContainerBuilder();
        $container->register('clock', MockClock::class)->setSynthetic(true)->setPublic(true);

        foreach ([new PhilPollBundle(), new PhilElectionsBundle()] as $bundle) {
            $bundle->build($container);
            $extension = $bundle->getContainerExtension();
            self::assertInstanceOf(ExtensionInterface::class, $extension);
            $container->registerExtension($extension);
        }

        $container->loadFromExtension('phil_poll', ['store' => 'memory']);
        $container->loadFromExtension('phil_elections', ['store' => 'memory', 'managers' => ['boss'], 'scrutineers' => ['judge']]);
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->getAlias(PollPolicy::class)->setPublic(true);
            }
        });
        $container->compile(true);
        $container->set('clock', $clock);

        $policy = $container->get(PollPolicy::class);
        self::assertSame(ElectionPollPolicy::class, $policy::class);

        $elections = $container->get(Elections::class);
        $cycle = $container->get(ElectionCycle::class);
        $candidacies = $container->get(Candidacies::class);
        $ballots = $container->get(Ballots::class);
        $pages = $container->get(ElectionPages::class);
        $polls = $container->get(Polls::class);
        self::assertInstanceOf(Elections::class, $elections);
        self::assertInstanceOf(ElectionCycle::class, $cycle);
        self::assertInstanceOf(Candidacies::class, $candidacies);
        self::assertInstanceOf(Ballots::class, $ballots);
        self::assertInstanceOf(ElectionPages::class, $pages);
        self::assertInstanceOf(Polls::class, $polls);

        $election = $elections->create('boss', 'forum', 'Moderators 2027', 1, Schedule::of(
            new DateTimeImmutable('2026-12-05 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-10 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-12 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-15 00:00:00 UTC'),
            new DateTimeImmutable('2026-12-11 00:00:00 UTC'),
            2,
        ));
        $elections->announce('boss', $election->id());
        $clock->modify('2026-12-05 00:00:00 UTC');
        $cycle->run();
        $ann = $candidacies->stand('ann', $election->id(), 'Ann');
        $bob = $candidacies->stand('bob', $election->id(), 'Bob');
        $candidacies->stand('cat', $election->id(), 'Cat');
        $clock->modify('2026-12-11 00:00:00 UTC');
        $cycle->run();
        $ballots->vote('eve', $election->id(), [$bob->id(), $ann->id()]);
        $ballots->vote('fay', $election->id(), [$bob->id()]);

        $clock->modify('2026-12-12 00:00:00 UTC');
        $cycle->run();

        self::assertSame(CandidacyState::Eliminated, $pages->candidacyOf($election->id(), 'cat')?->state());
        self::assertSame(2, $pages->primaryCount($election->id(), null)?->standingOf($bob->id())?->score);
        self::assertSame(['created', 'announced', 'nominations_opened', 'nominations_closed', 'primary_opened', 'eliminated', 'ballot_opened'], array_map(static fn (Decision $decision): string => $decision->kind->value, $pages->decisions($election->id(), null)));

        $pollId = (string) $pages->election($election->id(), null)->pollId();
        $ballots->vote('eve', $election->id(), [$bob->id(), $ann->id()]);
        $ballots->vote('fay', $election->id(), [$bob->id()]);

        self::assertFalse($polls->maySeeResults($polls->get($pollId), ResourceReference::of('member', 'boss')));

        $clock->modify('2026-12-15 00:00:00 UTC');
        $cycle->run();
        $published = $elections->publish('judge', $election->id());

        self::assertSame(ElectionPhase::Published, $published->phase());
        self::assertSame([$bob->id()], $published->elected());
    }
}
