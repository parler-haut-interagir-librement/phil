<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use DateTimeImmutable;
use Phil\SuggestedEdits\InMemorySuggestionStore;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\SuggestionStatus;
use Phil\SuggestedEdits\Target;
use Phil\TextDiff\Tokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemorySuggestionStore::class)]
final class InMemorySuggestionStoreTest extends TestCase
{
    public function testASuggestionIsFoundReplacedAndRemoved(): void
    {
        $store = new InMemorySuggestionStore();
        $suggestion = $this->suggestion('01B', 'alice', Target::of('a:1'));
        $store->save($suggestion);

        self::assertSame($suggestion, $store->find('01B'));
        self::assertNull($store->find('01C'));

        $rejected = $suggestion->decided(SuggestionStatus::Rejected, 'rita', new DateTimeImmutable(), 'No');
        $store->save($rejected);
        self::assertSame($rejected, $store->find('01B'));

        $store->remove('01B');
        self::assertNull($store->find('01B'));
    }

    public function testADecisionIsWrittenOnlyWhileTheSuggestionWaits(): void
    {
        $store = new InMemorySuggestionStore();
        $suggestion = $this->suggestion('01B', 'alice', Target::of('a:1'));
        $accepted = $suggestion->decided(SuggestionStatus::Accepted, 'rita', new DateTimeImmutable());

        self::assertFalse($store->decide($accepted), 'no suggestion to decide');
        self::assertNull($store->find('01B'));

        $store->save($suggestion);
        self::assertTrue($store->decide($accepted));
        self::assertSame($accepted, $store->find('01B'));

        self::assertFalse($store->decide($suggestion->decided(SuggestionStatus::Rejected, 'bob', new DateTimeImmutable(), 'No')), 'another decision came first');
        self::assertFalse($store->decide($suggestion->withdrawn(new DateTimeImmutable())));
        self::assertSame($accepted, $store->find('01B'));
    }

    public function testTheWaitingSuggestionsOfATargetTheOldestFirst(): void
    {
        $store = $this->filled();

        self::assertSame(['01A', '01C'], $this->ids($store->pendingFor(Target::of('a:1'))));
        self::assertSame(['01D'], $this->ids($store->pendingFor(Target::of('a:1', 'b'))));
        self::assertSame(2, $store->countPendingFor(Target::of('a:1')));
        self::assertSame(0, $store->countPendingFor(Target::of('a:2')));
        self::assertSame(2, $store->countPendingBy('alice'));
        self::assertSame(1, $store->countPendingBy('bob'));
        self::assertSame(0, $store->countPendingBy('rita'));
    }

    public function testTheWaitingSuggestionsByPages(): void
    {
        $store = $this->filled();

        self::assertSame(['01A', '01C', '01D'], $this->ids($store->pending(10)));
        self::assertSame(['01A', '01C'], $this->ids($store->pending(2)));
        self::assertSame(['01C', '01D'], $this->ids($store->pending(2, '01A')));
        self::assertSame(['01D'], $this->ids($store->pending(2, '01C')));
        self::assertSame([], $this->ids($store->pending(2, '01D')));
        self::assertSame(['01C', '01D'], $this->ids($store->pending(5, '01B')));
    }

    public function testTheSuggestionsAMemberWroteOrReviewed(): void
    {
        $store = $this->filled();

        self::assertSame(['01A', '01B', '01D'], $this->ids($store->involving('alice')));
        self::assertSame(['01B'], $this->ids($store->involving('rita')));
        self::assertSame([], $this->ids($store->involving('nobody')));
    }

    private function filled(): InMemorySuggestionStore
    {
        $store = new InMemorySuggestionStore();
        $store->save($this->suggestion('01D', 'alice', Target::of('a:1', 'b')));
        $store->save($this->suggestion('01C', 'bob', Target::of('a:1')));
        $store->save($this->suggestion('01B', 'alice', Target::of('a:1'))->decided(SuggestionStatus::Rejected, 'rita', new DateTimeImmutable(), 'No'));
        $store->save($this->suggestion('01A', 'alice', Target::of('a:1')));

        return $store;
    }

    private function suggestion(string $id, string $author, Target $target): Suggestion
    {
        return new Suggestion($id, $target, $author, 'a', 'b', Tokenizer::Words, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'));
    }

    /**
     * @param list<Suggestion> $suggestions
     *
     * @return list<string>
     */
    private function ids(array $suggestions): array
    {
        return array_map(static fn (Suggestion $suggestion): string => $suggestion->id, $suggestions);
    }
}
