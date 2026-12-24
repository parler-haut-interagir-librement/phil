<?php

declare(strict_types=1);

namespace Phil\AiBundle\Tests\Unit\Application;

use Phil\AiBundle\Application\AiTasks;
use Phil\AiBundle\Application\Completion;
use Phil\AiBundle\Application\PriceList;
use Phil\AiBundle\Application\Quota;
use Phil\AiBundle\Application\RunningPlace;
use Phil\AiBundle\Application\TaskCatalog;
use Phil\AiBundle\Application\TaskDefinition;
use Phil\AiBundle\Application\TaskRequest;
use Phil\AiBundle\Domain\ValueObject\TaskKind;
use Phil\AiBundle\Domain\ValueObject\Tokens;
use Phil\AiBundle\Infrastructure\Memory\InMemoryJournalRepository;
use Phil\AiBundle\Tests\Unit\Fixture\Prompts;
use Phil\AiBundle\Tests\Unit\Fixture\RecordingSemaphoreStore;
use Phil\AiBundle\Tests\Unit\Fixture\ScriptedCompletions;
use Phil\UsageMeter\InMemoryUsageStore;
use Phil\UsageMeter\Meters;
use Phil\UsageMeter\UsageMeter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Semaphore\Exception\SemaphoreExpiredException;
use Symfony\Component\Semaphore\Key;
use Symfony\Component\Semaphore\SemaphoreFactory;

#[CoversClass(RunningPlace::class)]
#[CoversClass(AiTasks::class)]
#[CoversClass(Quota::class)]
final class RunningPlaceTest extends TestCase
{
    public function testAStreamRenewsItsPlaceEachThirdOfItsTimeToLive(): void
    {
        $store = new RecordingSemaphoreStore();

        self::assertSame(['a', 'b', 'c', 'd'], $this->stream($store, 50.0));
        self::assertSame(['save 300', 'renew 300', 'renew 300', 'delete'], $store->calls);
    }

    public function testAShortStreamRenewsNothingAndAShorterTimeToLiveRenewsSooner(): void
    {
        $store = new RecordingSemaphoreStore();
        $this->stream($store, 24.75);
        self::assertSame(['save 300', 'delete'], $store->calls);

        $store = new RecordingSemaphoreStore();
        $this->stream($store, 24.75, 90.0);
        self::assertSame(['save 90', 'renew 90', 'renew 90', 'delete'], $store->calls);
    }

    public function testAPlaceLostIsNotAskedForAgainAndTheAnswerGoesOn(): void
    {
        $store = new RecordingSemaphoreStore([new SemaphoreExpiredException(new Key('x', 1), 'gone')]);

        self::assertSame(['a', 'b', 'c', 'd'], $this->stream($store, 100.0));
        self::assertSame(['save 300', 'renew 300', 'delete'], $store->calls);
    }

    public function testAStoreThatDoesNotAnswerIsAskedAgainAfterTheNextThird(): void
    {
        $store = new RecordingSemaphoreStore([new RuntimeException('down')]);

        self::assertSame(['a', 'b', 'c', 'd'], $this->stream($store, 50.0));
        self::assertSame(['save 300', 'renew 300', 'renew 300', 'delete'], $store->calls);
    }

    public function testAStreamLeftGivesItsPlaceBackOnce(): void
    {
        $store = new RecordingSemaphoreStore();
        $stream = $this->tasks($store, 0.0, 300.0)->stream(new TaskRequest('draft.rewrite', 'project-1', 'en'));

        foreach ($stream as $piece) {
            self::assertSame('a', $piece);

            break;
        }

        unset($stream, $piece);
        gc_collect_cycles();

        self::assertSame(['save 300', 'delete'], $store->calls);
    }

    /**
     * @return list<string>
     */
    private function stream(RecordingSemaphoreStore $store, float $pause, float $placeTtl = 300.0): array
    {
        return iterator_to_array($this->tasks($store, $pause, $placeTtl)->stream(new TaskRequest('draft.rewrite', 'project-1', 'en')), false);
    }

    private function tasks(RecordingSemaphoreStore $store, float $pause, float $placeTtl): AiTasks
    {
        $clock = new MockClock('2026-11-06 10:00:00 UTC');

        return new AiTasks(
            new TaskCatalog(new TaskDefinition(TaskKind::fromString('draft.rewrite'), 'main', 'model-a', [], 1)),
            Prompts::templates(),
            new ScriptedCompletions(new Completion('abcd', Tokens::none()), null, $clock, 0.0, ['a', 'b', 'c', 'd'], $pause),
            new InMemoryJournalRepository(),
            new PriceList('USD', []),
            $clock,
            quota: new Quota(new UsageMeter(new Meters(), new InMemoryUsageStore(), $clock), semaphores: new SemaphoreFactory($store), concurrency: 1, placeTtl: $placeTtl),
        );
    }
}
