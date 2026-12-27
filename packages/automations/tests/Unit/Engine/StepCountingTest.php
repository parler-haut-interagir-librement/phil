<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Unit\Engine;

use DateTimeImmutable;
use Override;
use Phil\Automations\Catalogue\Catalogue;
use Phil\Automations\Contract\RunStore;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Definition\AutomationDefinition;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Definition\Condition;
use Phil\Automations\Definition\InMemoryDefinitions;
use Phil\Automations\Definition\Step;
use Phil\Automations\Definition\TriggerReference;
use Phil\Automations\Engine\AutomationEngine;
use Phil\Automations\Engine\Payload;
use Phil\Automations\Expression\ExpressionConditions;
use Phil\Automations\Run\AutomationRun;
use Phil\Automations\Run\InMemoryRunStore;
use Phil\Automations\Run\InMemoryStepCounts;
use Phil\Automations\Run\RunId;
use Phil\Automations\Run\RunState;
use Phil\Automations\Run\StepCount;
use Phil\Automations\Tests\Unit\Fixture\BrokenStepCounts;
use Phil\Automations\Tests\Unit\Fixture\OrderPaid;
use Phil\Automations\Tests\Unit\Fixture\OrderPaidTrigger;
use Phil\Automations\Tests\Unit\Fixture\RecordingBus;
use Phil\Automations\Tests\Unit\Fixture\RecordingLogger;
use Phil\Automations\Tests\Unit\Fixture\ScriptedAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * What the engine counts at each step a run leaves.
 */
#[CoversClass(AutomationEngine::class)]
#[CoversClass(AutomationRun::class)]
#[CoversClass(StepCount::class)]
final class StepCountingTest extends TestCase
{
    private MockClock $clock;

    private InMemoryStepCounts $counts;

    private InMemoryRunStore $runs;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-26 10:00:00 UTC');
        $this->counts = new InMemoryStepCounts();
        $this->runs = new InMemoryRunStore();
    }

    public function testEachKindOfStepIsCountedWhereTheRunsLeaveIt(): void
    {
        $definition = $this->definition([
            Step::filter('paid', Condition::expression("payload['plan'] != 'free'")),
            Step::branch('is-pro', Condition::expression("payload['plan'] == 'pro'"), [Step::action('thank', 'test.act')], [Step::action('offer', 'test.act')]),
            Step::delay('wait', 60),
            Step::action('ask', 'test.act'),
        ]);
        $engine = $this->engine($definition, new ScriptedAction());

        foreach (['1' => 'pro', '2' => 'basic', '3' => 'free', '4' => 'pro'] as $order => $plan) {
            [$id] = $engine->handle(new OrderPaid((string) $order, 'customer-7', $plan));
            $engine->advance($id);
        }

        $before = [new StepCount('paid', 3, 1), new StepCount('is-pro', 3), new StepCount('thank', 2), new StepCount('offer', 1), new StepCount('wait', 3)];
        self::assertEquals([...$before, new StepCount('ask')], StepCount::ofEach($definition, $this->counts));

        $this->clock->sleep(60);
        $engine->advance(RunId::for($definition->id, 'order:1'));

        self::assertEquals([...$before, new StepCount('ask', 1)], StepCount::ofEach($definition, $this->counts));
    }

    public function testATrailingDelayIsCounted(): void
    {
        $definition = $this->definition([Step::delay('wait', 60)]);
        $this->start($this->engine($definition, new ScriptedAction()));

        self::assertEquals([new StepCount('wait', 1)], StepCount::ofEach($definition, $this->counts));
    }

    public function testARetryIsNotCountedAndTheFinalFailureIsOnce(): void
    {
        $definition = $this->definition([Step::delay('wait', 1), Step::action('one', 'test.act', null, 1), Step::action('two', 'test.act')]);
        $engine = $this->engine($definition, new ScriptedAction('test.act', [new RuntimeException('Down.')]));
        $id = $this->start($engine);

        $this->clock->sleep(1);
        $engine->advance($id);
        self::assertEquals([new StepCount('wait', 1)], $this->counts->of($definition->id, 1));

        $this->clock->sleep(30);
        $engine->advance($id);
        self::assertEquals([new StepCount('wait', 1), new StepCount('one', failed: 1), new StepCount('two')], StepCount::ofEach($definition, $this->counts));
    }

    public function testAnActionThatWorksAfterARetryIsCountedOnce(): void
    {
        $definition = $this->definition([Step::filter('paid', Condition::expression('true')), Step::action('one', 'test.act', null, 1)]);
        $engine = $this->engine($definition, new ScriptedAction('test.act', [new RuntimeException('Down.'), Payload::of(['n' => 1])]));
        $id = $this->start($engine);

        $this->clock->sleep(30);
        $engine->advance($id);

        self::assertEquals([new StepCount('paid', 1), new StepCount('one', 1)], StepCount::ofEach($definition, $this->counts));
    }

    public function testAConditionThatFailsIsCountedAsAFailureOfItsStep(): void
    {
        $definition = $this->definition([Step::action('one', 'test.act'), Step::filter('broken', Condition::expression("payload['missing'] == 1"))]);
        $id = $this->start($this->engine($definition, new ScriptedAction()));

        self::assertSame(RunState::Failed, $this->runs->get($id)?->state);
        self::assertEquals([new StepCount('one', 1), new StepCount('broken', failed: 1)], StepCount::ofEach($definition, $this->counts));
    }

    /**
     * The worker that loses the run to another counts nothing: the other one does the step, and counts it.
     */
    public function testARunLostToAnotherWorkerIsNotCounted(): void
    {
        $definition = $this->definition([Step::action('one', 'test.act')]);
        $lost = new class($this->runs) implements RunStore {
            private int $saves = 0;

            public function __construct(private readonly RunStore $inner)
            {
            }

            #[Override]
            public function create(AutomationRun $run): bool
            {
                return $this->inner->create($run);
            }

            #[Override]
            public function get(RunId $id): ?AutomationRun
            {
                return $this->inner->get($id);
            }

            #[Override]
            public function save(AutomationRun $run): bool
            {
                return 1 === ++$this->saves && $this->inner->save($run);
            }

            #[Override]
            public function due(DateTimeImmutable $now, int $limit): array
            {
                return $this->inner->due($now, $limit);
            }

            #[Override]
            public function purge(DateTimeImmutable $before): int
            {
                return $this->inner->purge($before);
            }
        };

        $this->start($this->engine($definition, new ScriptedAction(), runs: $lost));

        self::assertSame([], $this->counts->of($definition->id, 1));
    }

    public function testACountThatCannotBeWrittenIsLoggedAndTheRunGoesOn(): void
    {
        $logger = new RecordingLogger();
        $definition = $this->definition([Step::action('one', 'test.act'), Step::action('two', 'test.act')]);
        $id = $this->start($this->engine($definition, new ScriptedAction(), new BrokenStepCounts(), $logger));

        self::assertSame(RunState::Completed, $this->runs->get($id)?->state);
        self::assertCount(2, $logger->records);
        self::assertSame(['warning', 'A run that left the step {step} of {automation} was not counted.'], [$logger->records[0]['level'], $logger->records[0]['message']]);
        self::assertEquals(['step' => 'one', 'automation' => 'a', 'exception' => new RuntimeException('The table is gone.')], ['exception' => new RuntimeException('The table is gone.')] + $logger->records[0]['context']);
        self::assertInstanceOf(RuntimeException::class, $logger->records[0]['context']['exception'] ?? null);
    }

    public function testNothingIsLeftToCountOnAStoredRun(): void
    {
        $definition = $this->definition([Step::delay('wait', 60), Step::action('one', 'test.act')]);
        $id = $this->start($this->engine($definition, new ScriptedAction()));

        self::assertSame([], $this->runs->get($id)?->uncounted);
    }

    /**
     * @param non-empty-list<Step> $steps
     */
    private function definition(array $steps): AutomationDefinition
    {
        return new AutomationDefinition(AutomationId::fromString('a'), 1, 'A', TriggerReference::of('shop.order_paid'), $steps);
    }

    private function engine(AutomationDefinition $definition, ScriptedAction $action, ?StepCounts $counts = null, ?RecordingLogger $logger = null, ?RunStore $runs = null): AutomationEngine
    {
        return new AutomationEngine(
            new Catalogue([new OrderPaidTrigger()], [$action], [new ExpressionConditions()]),
            new InMemoryDefinitions([$definition]),
            $runs ?? $this->runs,
            new RecordingBus(),
            $this->clock,
            $logger,
            counts: $counts ?? $this->counts,
        );
    }

    private function start(AutomationEngine $engine): RunId
    {
        [$id] = $engine->handle(new OrderPaid('42', 'customer-7', 'pro'));
        $engine->advance($id);

        return $id;
    }
}
