<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Revision;

use DateTimeImmutable;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\Exception\StalePurge;
use Phil\ContentArchive\Revision\PurgeDecision;
use Phil\ContentArchive\Revision\PurgePlan;
use Phil\ContentArchive\Revision\PurgeReason;
use Phil\ContentArchive\Revision\Revision;
use Phil\ContentArchive\Revision\RevisionHistory;
use Phil\ContentArchive\Revision\RevisionPurge;
use Phil\ContentArchive\Revision\Revisions;
use Phil\ContentArchive\Tests\Unit\Fixture\MemoryRevisionStore;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RevisionPurge::class)]
#[CoversClass(PurgePlan::class)]
#[CoversClass(PurgeDecision::class)]
#[CoversClass(PurgeReason::class)]
#[CoversClass(StalePurge::class)]
final class RevisionPurgeTest extends TestCase
{
    /**
     * Each revision is written `text` and its signs: `*` current, `p` public, `n` named, `a` saved by the editor alone.
     *
     * @param list<string> $history
     * @param list<string> $reasons
     */
    #[DataProvider('histories')]
    public function testWhatAPurgeKeeps(array $history, int $drafts, array $reasons): void
    {
        $plan = new RevisionPurge($this->store($history), new Revisions(Samples::models()))->preview(Samples::ref('page:42'), $drafts);

        self::assertSame($reasons, array_map(static fn (PurgeDecision $decision): string => $decision->reason->value, $plan->decisions));
        self::assertCount(\count($history), [...$plan->kept(), ...$plan->removed()]);
        self::assertTrue(array_all($plan->removed(), static fn (PurgeDecision $decision): bool => \in_array($decision->reason, [PurgeReason::Repeated, PurgeReason::OverQuota], true)));
        self::assertSame($drafts, $plan->drafts);
    }

    /**
     * @return iterable<string, array{list<string>, int, list<string>}>
     */
    public static function histories(): iterable
    {
        yield 'the latest drafts' => [['A', 'B', 'C', 'D *'], 2, ['over-quota', 'recent', 'recent', 'current']];
        yield 'no draft' => [['A', 'B', 'C *'], 0, ['over-quota', 'over-quota', 'current']];
        yield 'the landmarks' => [['A p', 'B n', 'C', 'D *'], 0, ['published', 'labelled', 'over-quota', 'current']];
        yield 'a text takes one place' => [['A', 'B', 'B', 'B', 'C *'], 2, ['recent', 'repeated', 'repeated', 'recent', 'current']];
        yield 'over the quota, a text goes whole' => [['A', 'A', 'B', 'C *'], 1, ['over-quota', 'over-quota', 'recent', 'current']];
        yield 'beside a landmark' => [['A', 'A p', 'A', 'B *'], 5, ['repeated', 'published', 'repeated', 'current']];
        yield 'a draft after the current one, of the same text' => [['A', 'B *', 'B'], 5, ['recent', 'current', 'repeated']];
        yield 'a draft after the current one' => [['A *', 'B'], 1, ['current', 'recent']];
        yield 'a text brought back' => [['A', 'B', 'A *'], 1, ['over-quota', 'recent', 'current']];
        yield 'the saves of the editor' => [['A', 'X a', 'A', 'Y a', 'B *'], 1, ['repeated', 'autosave', 'recent', 'autosave', 'current']];
        yield 'a save of the editor that is a landmark' => [['A a p', 'B a n', 'C a *'], 0, ['published', 'labelled', 'current']];
        yield 'one revision' => [['A *'], 0, ['current']];
    }

    public function testAHundredSavesThatMoveACounterTakeOnePlace(): void
    {
        $revisions = [self::revision('r0', 'A')];

        for ($views = 1; $views <= 100; ++$views) {
            $revisions[] = new Revision('r'.$views, new DateTimeImmutable('2026-12-23'), ['title' => 'B', 'views' => $views]);
        }

        $revisions[] = self::revision('r101', 'C');
        $purge = new RevisionPurge(new MemoryRevisionStore(new RevisionHistory(Samples::ref('page:42'), $revisions, 'r101')), new Revisions(Samples::models()));

        self::assertSame(['r0', 'r100', 'r101'], array_map(static fn (PurgeDecision $decision): string => $decision->revision->id, $purge->preview(Samples::ref('page:42'), 2)->kept()));
    }

    public function testTwentyDraftsByDefault(): void
    {
        $history = [];

        for ($draft = 0; $draft < 25; ++$draft) {
            $history[] = 'T'.$draft;
        }

        self::assertCount(21, new RevisionPurge($this->store([...$history, 'Z *']))->preview(Samples::ref('page:42'))->kept());
    }

    public function testAPlanIsCarriedOut(): void
    {
        $store = $this->store(['A', 'B', 'C', 'D *']);
        $purge = new RevisionPurge($store);

        self::assertSame(2, $purge->apply($purge->preview(Samples::ref('page:42'), 1)));
        self::assertSame([['page:42', ['r0', 'r1']]], $store->removed);
    }

    public function testNothingToRemoveAsksNothing(): void
    {
        $store = $this->store(['A', 'B *']);
        $purge = new RevisionPurge($store);

        self::assertSame(0, $purge->apply($purge->preview(Samples::ref('page:42'), 1)));
        self::assertSame([], $store->removed);
    }

    /**
     * @param list<string> $after
     */
    #[DataProvider('changedHistories')]
    public function testAHistoryThatChangedStopsThePurge(array $after): void
    {
        $store = $this->store(['A', 'B', 'C *']);
        $purge = new RevisionPurge($store);
        $plan = $purge->preview(Samples::ref('page:42'), 0);
        $store->history = $this->store($after)->history;

        try {
            $purge->apply($plan);
            self::fail('The purge is carried out.');
        } catch (StalePurge $stalePurge) {
            self::assertSame('The history of "page:42" changed since the purge was previewed.', $stalePurge->getMessage());
            self::assertSame([], $store->removed);
        }
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function changedHistories(): iterable
    {
        yield 'a new one' => [['A', 'B', 'C *', 'D']];
        yield 'another current one' => [['A', 'B *', 'C']];
        yield 'one made public' => [['A p', 'B', 'C *']];
        yield 'one named' => [['A n', 'B', 'C *']];
        yield 'one saved alone' => [['A a', 'B', 'C *']];
        yield 'one gone' => [['A', 'B *']];
    }

    #[DataProvider('wrongQuotas')]
    public function testAQuotaItCannotKeep(int $drafts): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('A purge keeps 0 to 10000 drafts.'));

        new RevisionPurge($this->store(['A *']))->preview(Samples::ref('page:42'), $drafts);
    }

    /**
     * @return iterable<array{int}>
     */
    public static function wrongQuotas(): iterable
    {
        yield [-1];
        yield [10_001];
    }

    public function testTheLargestQuota(): void
    {
        self::assertSame(10_000, new RevisionPurge($this->store(['A *']))->preview(Samples::ref('page:42'), 10_000)->drafts);
    }

    /**
     * @param list<string> $history
     */
    private function store(array $history): MemoryRevisionStore
    {
        $revisions = [];
        $current = '';

        foreach ($history as $position => $line) {
            $signs = explode(' ', $line);
            $revisions[] = self::revision('r'.$position, $signs[0], \array_slice($signs, 1));
            $current = \in_array('*', $signs, true) ? 'r'.$position : $current;
        }

        return new MemoryRevisionStore(new RevisionHistory(Samples::ref('page:42'), $revisions, $current));
    }

    /**
     * @param list<string> $signs
     */
    private static function revision(string $id, string $title, array $signs = []): Revision
    {
        return new Revision($id, new DateTimeImmutable('2026-12-23'), ['title' => $title], null, \in_array('a', $signs, true), \in_array('p', $signs, true), \in_array('n', $signs, true) ? 'nom' : '');
    }

    public function testARevisionInPlaceOfAnotherStopsThePurge(): void
    {
        $store = $this->store(['A', 'B *']);
        $purge = new RevisionPurge($store);
        $plan = $purge->preview(Samples::ref('page:42'), 0);
        $store->history = new RevisionHistory(Samples::ref('page:42'), [self::revision('autre', 'A'), self::revision('r1', 'B')], 'r1');
        $this->expectException(StalePurge::class);

        $purge->apply($plan);
    }

    public function testACounterThatMovesDoesNotStopThePurge(): void
    {
        $named = static fn (int $views): RevisionHistory => new RevisionHistory(Samples::ref('page:42'), [
            self::revision('r0', 'A'),
            new Revision('r1', new DateTimeImmutable('2026-12-23'), ['title' => 'B', 'views' => $views], label: "\xFF"),
        ], 'r1');
        $store = new MemoryRevisionStore($named(1));
        $purge = new RevisionPurge($store);
        $plan = $purge->preview(Samples::ref('page:42'), 0);
        $store->history = $named(2);

        self::assertSame(1, $purge->apply($plan));
    }

    public function testWhatIsRemovedIsAList(): void
    {
        $plan = new RevisionPurge($this->store(['A n', 'B', 'C *']))->preview(Samples::ref('page:42'), 0);

        self::assertSame(['r1'], array_map(static fn (PurgeDecision $decision): string => $decision->revision->id, $plan->removed()));
        self::assertSame(['r0', 'r2'], array_map(static fn (PurgeDecision $decision): string => $decision->revision->id, $plan->kept()));
    }
}
