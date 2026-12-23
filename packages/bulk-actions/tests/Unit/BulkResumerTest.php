<?php

declare(strict_types=1);

namespace Phil\BulkActions\Tests\Unit;

use Phil\BulkActions\BulkConfirmer;
use Phil\BulkActions\BulkResumer;
use Phil\BulkActions\Change\ChangeSet;
use Phil\BulkActions\Contract\RunDispatcher;
use Phil\BulkActions\Exception\InvalidInput;
use Phil\BulkActions\Internal\Check;
use Phil\BulkActions\Memory\InMemoryRunStore;
use Phil\BulkActions\Run\BulkRun;
use Phil\BulkActions\Run\ItemOutcome;
use Phil\BulkActions\Run\RunId;
use Phil\BulkActions\Selection\Selection;
use Phil\BulkActions\Tests\Support\Fixture;
use Phil\BulkActions\Tests\Support\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(BulkResumer::class)]
#[CoversClass(InMemoryRunStore::class)]
#[CoversClass(Check::class)]
final class BulkResumerTest extends TestCase
{
    private Fixture $fixture;

    private BulkResumer $resumer;

    protected function setUp(): void
    {
        $this->fixture = new Fixture();
        $this->fixture->products->seed(25);

        $this->resumer = new BulkResumer($this->fixture->runs, $this->fixture->dispatcher);
    }

    public function testARunWhoseMessageWasNeverSentIsDispatchedAgain(): void
    {
        $brokenBus = new class implements RunDispatcher {
            public ?RunId $lost = null;

            public function dispatch(RunId $run): void
            {
                $this->lost = $run;

                throw new RuntimeException('The bus is down.');
            }
        };
        $confirmer = new BulkConfirmer($this->fixture->targets, $this->fixture->authorizer, $this->fixture->selections, $this->fixture->runs, $brokenBus);

        try {
            $confirmer->start('ana', 'products', 'archive', Selection::identifiers(['p0001']), ChangeSet::none(), Fixture::now());
            self::fail('The failure of the bus was hidden.');
        } catch (RuntimeException) {
        }

        self::assertInstanceOf(RunId::class, $brokenBus->lost);
        self::assertSame(0, $this->resumer->resume(Fixture::now()->modify('+899 seconds')));
        self::assertSame([], $this->fixture->dispatcher->dispatched);

        self::assertSame(1, $this->resumer->resume(Fixture::now()->modify('+900 seconds')));
        self::assertSame([$brokenBus->lost->value], $this->fixture->dispatcher->dispatched);

        $this->fixture->executor->execute($brokenBus->lost, Fixture::now());
        self::assertSame(1, $this->fixture->stored($brokenBus->lost)->report()->count(ItemOutcome::Succeeded));
        self::assertSame(0, $this->resumer->resume(Fixture::now()->modify('+1 day')), 'A run that is over stays so.');
    }

    public function testEachChunkPutsTheRunsIdleTimeBack(): void
    {
        $run = $this->start(range(1, 25));
        $this->fixture->executor->execute($run->id, Fixture::now()->modify('+100 seconds'));

        self::assertSame(0, $this->resumer->resume(Fixture::now()->modify('+159 seconds'), 60));
        self::assertSame(1, $this->resumer->resume(Fixture::now()->modify('+160 seconds'), 60));
    }

    public function testTheOldestRunsAreDispatchedFirstUpToTheLimit(): void
    {
        $recent = $this->start([1], 20);
        $oldest = $this->start([2], 0);
        $middle = $this->start([3], 10);
        $dispatcher = new RecordingDispatcher();
        $resumer = new BulkResumer($this->fixture->runs, $dispatcher);

        self::assertSame(2, $resumer->resume(Fixture::now()->modify('+1 hour'), 60, 2));
        self::assertSame(3, $resumer->resume(Fixture::now()->modify('+1 hour'), 60, 3));
        self::assertSame([
            $oldest->id->value, $middle->id->value,
            $oldest->id->value, $middle->id->value, $recent->id->value,
        ], $dispatcher->dispatched);
    }

    public function testAHundredRunsAreDispatchedAtMostByDefault(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            $this->start([1]);
        }

        self::assertSame(100, $this->resumer->resume(Fixture::now()->modify('+1 hour')));
    }

    /**
     * @return iterable<string, array{int, int, InvalidInput|null}>
     */
    public static function bounds(): iterable
    {
        yield 'the shortest' => [60, 1, null];
        yield 'the longest' => [604_800, 1_000, null];
        yield 'too short an idle time' => [59, 1, InvalidInput::because('idleSeconds', 'must be a whole number from 60 to 604800')];
        yield 'too long an idle time' => [604_801, 1, InvalidInput::because('idleSeconds', 'must be a whole number from 60 to 604800')];
        yield 'no run' => [60, 0, InvalidInput::because('limit', 'must be a whole number from 1 to 1000')];
        yield 'too many runs' => [60, 1_001, InvalidInput::because('limit', 'must be a whole number from 1 to 1000')];
    }

    #[DataProvider('bounds')]
    public function testItsSettingsAreBounded(int $idleSeconds, int $limit, ?InvalidInput $refused): void
    {
        if ($refused instanceof InvalidInput) {
            $this->expectExceptionObject($refused);
        }

        self::assertSame(0, $this->resumer->resume(Fixture::now(), $idleSeconds, $limit));
    }

    /**
     * @param array<int> $products
     */
    private function start(array $products, int $seconds = 0): BulkRun
    {
        $items = Selection::identifiers(array_map(static fn (int $i): string => \sprintf('p%04d', $i), array_values($products)));

        return $this->fixture->confirmer->start('ana', 'products', 'archive', $items, ChangeSet::none(), Fixture::now()->modify('+'.$seconds.' seconds'));
    }
}
