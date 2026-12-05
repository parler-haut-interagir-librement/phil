<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use DateTimeImmutable;
use Phil\SuggestedEdits\Acceptance;
use Phil\SuggestedEdits\Event\SuggestionAccepted;
use Phil\SuggestedEdits\Event\SuggestionRejected;
use Phil\SuggestedEdits\Event\SuggestionSubmitted;
use Phil\SuggestedEdits\Event\SuggestionWithdrawn;
use Phil\SuggestedEdits\Exception\ChangeNotApplicable;
use Phil\SuggestedEdits\Exception\InvalidSuggestion;
use Phil\SuggestedEdits\Exception\LimitReached;
use Phil\SuggestedEdits\Exception\SuggestionRefused;
use Phil\SuggestedEdits\Exception\UnknownSuggestion;
use Phil\SuggestedEdits\InMemorySuggestionStore;
use Phil\SuggestedEdits\Limits;
use Phil\SuggestedEdits\SuggestedChange;
use Phil\SuggestedEdits\SuggestedEdits;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\SuggestionStatus;
use Phil\SuggestedEdits\Target;
use Phil\SuggestedEdits\Tests\Unit\Fixture\CountingStore;
use Phil\SuggestedEdits\Tests\Unit\Fixture\ListPolicy;
use Phil\SuggestedEdits\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\TextDiff\Tokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

#[CoversClass(SuggestedEdits::class)]
#[CoversClass(Acceptance::class)]
#[CoversClass(SuggestionSubmitted::class)]
#[CoversClass(SuggestionAccepted::class)]
#[CoversClass(SuggestionRejected::class)]
#[CoversClass(SuggestionWithdrawn::class)]
#[CoversClass(SuggestionRefused::class)]
#[CoversClass(LimitReached::class)]
#[CoversClass(UnknownSuggestion::class)]
final class SuggestedEditsTest extends TestCase
{
    private const string BASE = 'The quick brown fox jumps over the lazy dog.';

    private const string PROPOSED = 'The quick red fox jumps over the lazy cat.';

    private InMemorySuggestionStore $store;

    private ListPolicy $policy;

    private MockClock $clock;

    private RecordingDispatcher $events;

    private SuggestedEdits $edits;

    protected function setUp(): void
    {
        $this->store = new InMemorySuggestionStore();
        $this->policy = new ListPolicy();
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-04 10:00:00'));
        $this->events = new RecordingDispatcher();
        $this->edits = new SuggestedEdits($this->store, $this->policy, $this->clock, $this->events);
    }

    public function testASuggestionIsRecordedAndHeard(): void
    {
        $suggestion = $this->edits->submit('alice', Target::of('answer:42', 'p1'), self::BASE, self::PROPOSED, "Colour\r\nand animal", Tokenizer::Lines);

        self::assertTrue(Ulid::isValid($suggestion->id, Ulid::FORMAT_BASE_32));
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00'), Ulid::fromString($suggestion->id)->getDateTime());
        self::assertEquals(new Suggestion($suggestion->id, Target::of('answer:42', 'p1'), 'alice', self::BASE, self::PROPOSED, Tokenizer::Lines, "Colour\nand animal", new DateTimeImmutable('2026-12-04 10:00:00')), $suggestion);
        self::assertSame($suggestion, $this->store->find($suggestion->id));
        self::assertEquals([new SuggestionSubmitted($suggestion->id, 'answer:42', 'p1', 'alice')], $this->events->events);
        self::assertSame($suggestion, $this->edits->find($suggestion->id));
    }

    public function testWordsAreTheDefaultTokenizer(): void
    {
        self::assertSame(Tokenizer::Words, $this->submit()->tokenizer);
    }

    public function testWithoutADispatcherNothingIsHeard(): void
    {
        $edits = new SuggestedEdits($this->store, $this->policy, $this->clock);
        $suggestion = $edits->submit('alice', Target::of('a:1'), 'a', 'b', 'Why');
        $edits->accept($suggestion->id, 'rita', 'a');

        self::assertSame([], $this->events->events);
    }

    /**
     * @return iterable<string, array{string, string, string, string, non-empty-string}>
     */
    public static function invalidSubmissions(): iterable
    {
        yield 'author' => ['a@b.c', 'a', 'b', 'Why', 'A member is'];
        yield 'base not UTF-8' => ['alice', "a\xFF", 'b', 'Why', 'The base text is valid UTF-8 of at most 65536 bytes.'];
        yield 'base too long' => ['alice', str_repeat('a', 65537), 'b', 'Why', 'The base text is valid UTF-8 of at most 65536 bytes.'];
        yield 'proposed too long' => ['alice', 'a', str_repeat('a', 65537), 'Why', 'The proposed text is valid UTF-8 of at most 65536 bytes.'];
        yield 'summary' => ['alice', 'a', 'b', ' ', 'A summary is'];
        yield 'nothing changes' => ['alice', 'a', 'a', 'Why', 'The proposed text is the text seen: nothing changes.'];
    }

    /**
     * @param non-empty-string $message
     */
    #[DataProvider('invalidSubmissions')]
    public function testAnInvalidSubmissionThrows(string $author, string $base, string $proposed, string $summary, string $message): void
    {
        try {
            $this->edits->submit($author, Target::of('a:1'), $base, $proposed, $summary);
            self::fail('The submission was accepted.');
        } catch (InvalidSuggestion $invalidSuggestion) {
            self::assertStringStartsWith($message, $invalidSuggestion->getMessage());
        }

        self::assertSame([], $this->store->pending(10));
        self::assertSame([], $this->events->events);
    }

    public function testATextAtItsBoundIsAccepted(): void
    {
        $edits = new SuggestedEdits($this->store, $this->policy, $this->clock, null, new Limits(textBytes: 4));
        $suggestion = $edits->submit('alice', Target::of('a:1'), 'abcd', 'éé', 'Why');

        self::assertSame('éé', $suggestion->proposed);
        self::assertTrue($edits->review($suggestion->id, 'abcd')->changes[0]->applicable);

        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains('The current text is valid UTF-8 of at most 4 bytes.');

        $edits->review($suggestion->id, 'abcde');
    }

    public function testThePolicyDecidesWhoSuggests(): void
    {
        $this->expectExceptionObject(SuggestionRefused::policy());

        $this->edits->submit('mallory', Target::of('a:1'), 'a', 'b', 'Why');
    }

    public function testTheSuggestionsWaitingForATargetAreBounded(): void
    {
        $edits = new SuggestedEdits($this->store, $this->policy, $this->clock, null, new Limits(pendingPerTarget: 2));
        $edits->submit('alice', Target::of('a:1'), 'a', 'b', 'Why');

        $first = $edits->submit('bob', Target::of('a:1'), 'a', 'c', 'Why');
        $edits->submit('carol', Target::of('a:1', 'block'), 'a', 'c', 'Why');

        try {
            $edits->submit('carol', Target::of('a:1'), 'a', 'd', 'Why');
            self::fail('A third suggestion waits for the target.');
        } catch (LimitReached $limitReached) {
            self::assertSame('2 suggestions already wait for this content.', $limitReached->getMessage());
        }

        $edits->withdraw($first->id, 'bob');
        self::assertSame('d', $edits->submit('carol', Target::of('a:1'), 'a', 'd', 'Why')->proposed);
    }

    public function testTheSuggestionsWaitingFromAMemberAreBounded(): void
    {
        $edits = new SuggestedEdits($this->store, $this->policy, $this->clock, null, new Limits(pendingPerAuthor: 2));
        $edits->submit('alice', Target::of('a:1'), 'a', 'b', 'Why');
        $edits->submit('alice', Target::of('a:2'), 'a', 'b', 'Why');
        $edits->submit('bob', Target::of('a:3'), 'a', 'b', 'Why');

        $this->expectExceptionObject(LimitReached::author(2));

        $edits->submit('alice', Target::of('a:3'), 'a', 'b', 'Why');
    }

    public function testTheLimitsAreTwentyAndFiftyByDefault(): void
    {
        for ($index = 0; $index < 20; ++$index) {
            $this->store->save(new Suggestion('01A'.$index, Target::of('a:1'), 'author'.$index, 'a', 'b', Tokenizer::Words, 'Why', new DateTimeImmutable()));
        }

        try {
            $this->edits->submit('alice', Target::of('a:1'), 'a', 'b', 'Why');
            self::fail('A twenty-first suggestion waits for the target.');
        } catch (LimitReached $limitReached) {
            self::assertSame('20 suggestions already wait for this content.', $limitReached->getMessage());
        }

        for ($index = 0; $index < 50; ++$index) {
            $this->store->save(new Suggestion('01B'.$index, Target::of('b:'.$index), 'alice', 'a', 'b', Tokenizer::Words, 'Why', new DateTimeImmutable()));
        }

        $this->expectExceptionObject(LimitReached::author(50));

        $this->edits->submit('alice', Target::of('c:1'), 'a', 'b', 'Why');
    }

    public function testAReviewReadsTheSuggestionAgainstTheCurrentText(): void
    {
        $suggestion = $this->submit();
        $review = $this->edits->review($suggestion->id, 'The quick green fox jumps over the lazy dog.');

        self::assertSame($suggestion, $review->suggestion);
        self::assertSame('The quick green fox jumps over the lazy dog.', $review->current);
        self::assertSame([false, true], array_map(static fn (SuggestedChange $change): bool => $change->applicable, $review->changes));
    }

    public function testAReviewOfAnUnknownSuggestionThrows(): void
    {
        $this->expectException(UnknownSuggestion::class);
        $this->expectExceptionMessageIsOrContains('No suggestion has the identifier "nope".');

        $this->edits->review('nope', 'a');
    }

    public function testALongUnknownIdentifierIsCutInTheMessage(): void
    {
        $this->expectExceptionMessageIsOrContains('No suggestion has the identifier "'.str_repeat('a', 39).'…".');

        $this->edits->find(str_repeat('a', 100));
    }

    public function testAWholeAcceptanceGivesTheTextAndTheCoauthor(): void
    {
        $suggestion = $this->submit();
        $this->clock->modify('+1 hour');
        $acceptance = $this->edits->accept($suggestion->id, 'rita', 'A quick brown fox jumps over the lazy dog.');

        self::assertSame('A quick red fox jumps over the lazy cat.', $acceptance->text);
        self::assertSame('alice', $acceptance->coauthor());
        self::assertSame([0, 1], $acceptance->changes);
        self::assertTrue($acceptance->whole);
        self::assertEquals($suggestion->decided(SuggestionStatus::Accepted, 'rita', new DateTimeImmutable('2026-12-04 11:00:00')), $acceptance->suggestion);
        self::assertEquals($acceptance->suggestion, $this->store->find($suggestion->id));
        self::assertEquals(new SuggestionAccepted($suggestion->id, 'answer:42', null, 'rita', 'alice', true), $this->events->events[1]);
    }

    public function testAPartialAcceptance(): void
    {
        $suggestion = $this->submit();
        $acceptance = $this->edits->accept($suggestion->id, 'rita', self::BASE, [1]);

        self::assertSame('The quick brown fox jumps over the lazy cat.', $acceptance->text);
        self::assertSame([1], $acceptance->changes);
        self::assertFalse($acceptance->whole);
        self::assertSame(SuggestionStatus::PartlyAccepted, $acceptance->suggestion->status);
        self::assertEquals(new SuggestionAccepted($suggestion->id, 'answer:42', null, 'rita', 'alice', false), $this->events->events[1]);
    }

    public function testListingEveryChangeIsAWholeAcceptance(): void
    {
        $acceptance = $this->edits->accept($this->submit()->id, 'rita', self::BASE, [1, 0]);

        self::assertTrue($acceptance->whole);
        self::assertSame([0, 1], $acceptance->changes);
        self::assertSame(SuggestionStatus::Accepted, $acceptance->suggestion->status);
    }

    public function testAStaleChangeKeepsTheSuggestionWaiting(): void
    {
        $suggestion = $this->submit();

        try {
            $this->edits->accept($suggestion->id, 'rita', 'The quick green fox jumps over the lazy dog.');
            self::fail('A stale change was accepted.');
        } catch (ChangeNotApplicable $changeNotApplicable) {
            self::assertSame([0], $changeNotApplicable->changes);
        }

        self::assertTrue($this->edits->find($suggestion->id)->isPending());
        self::assertCount(1, $this->events->events);
        self::assertSame('The quick green fox jumps over the lazy cat.', $this->edits->accept($suggestion->id, 'rita', 'The quick green fox jumps over the lazy dog.', [1])->text);
    }

    public function testAnInvalidReviewerIsRefusedFirst(): void
    {
        $this->expectException(InvalidSuggestion::class);

        $this->edits->accept('nope', 'a@b.c', 'a');
    }

    public function testAMemberNeverDecidesTheirOwnSuggestion(): void
    {
        $suggestion = $this->edits->submit('bob', Target::of('a:1'), 'a', 'b', 'Why');

        foreach ([fn (): Acceptance => $this->edits->accept($suggestion->id, 'bob', 'a'), fn (): Suggestion => $this->edits->reject($suggestion->id, 'bob', 'No')] as $decide) {
            try {
                $decide();
                self::fail('The author decided their own suggestion.');
            } catch (SuggestionRefused $exception) {
                self::assertSame(SuggestionRefused::OWN, $exception->reason);
                self::assertSame('A member never reviews their own suggestion.', $exception->getMessage());
            }
        }

        self::assertSame(0, $this->policy->reviewQuestions);
    }

    public function testADecidedSuggestionIsNotDecidedAgain(): void
    {
        $suggestion = $this->submit();
        $this->edits->reject($suggestion->id, 'rita', 'No');

        foreach ([fn (): Acceptance => $this->edits->accept($suggestion->id, 'bob', self::BASE), fn (): Suggestion => $this->edits->reject($suggestion->id, 'mallory', 'No'), fn (): Suggestion => $this->edits->withdraw($suggestion->id, 'alice')] as $decide) {
            try {
                $decide();
                self::fail('A decided suggestion was decided again.');
            } catch (SuggestionRefused $exception) {
                self::assertSame(SuggestionRefused::DECIDED, $exception->reason);
                self::assertSame('The suggestion is no longer waiting for a review.', $exception->getMessage());
            }
        }
    }

    public function testOfTwoDecisionsAtOnceOnlyTheFirstIsKept(): void
    {
        $store = new CountingStore();
        $edits = new SuggestedEdits($store, $this->policy, $this->clock, $this->events);
        $suggestion = $edits->submit('alice', Target::of('answer:42'), self::BASE, self::PROPOSED, 'Colour and animal');
        $rejected = $suggestion->decided(SuggestionStatus::Rejected, 'bob', new DateTimeImmutable('2026-12-04 10:00:00'), 'No');

        foreach ([static fn (): Acceptance => $edits->accept($suggestion->id, 'rita', self::BASE), static fn (): Suggestion => $edits->reject($suggestion->id, 'rita', 'Not now'), static fn (): Suggestion => $edits->withdraw($suggestion->id, 'alice')] as $decide) {
            $store->save($suggestion);
            $store->beforeDecide = static function (InMemorySuggestionStore $inner) use ($rejected): void {
                self::assertTrue($inner->decide($rejected));
            };
            $this->events->events = [];

            try {
                $decide();
                self::fail('A decision taken meanwhile was overwritten.');
            } catch (SuggestionRefused $exception) {
                self::assertSame(SuggestionRefused::DECIDED, $exception->reason);
            }

            self::assertSame($rejected, $store->find($suggestion->id), 'the first decision is kept');
            self::assertSame([], $this->events->events, 'the second decision is never heard');
        }
    }

    public function testThePolicyDecidesWhoReviews(): void
    {
        $suggestion = $this->submit();

        try {
            $this->edits->accept($suggestion->id, 'mallory', self::BASE);
            self::fail('The policy was not asked.');
        } catch (SuggestionRefused $suggestionRefused) {
            self::assertSame(SuggestionRefused::POLICY, $suggestionRefused->reason);
            self::assertSame('The policy does not let this member do this.', $suggestionRefused->getMessage());
        }

        $this->expectExceptionObject(SuggestionRefused::policy());

        $this->edits->reject($suggestion->id, 'mallory', 'No');
    }

    public function testARejectionKeepsItsReason(): void
    {
        $suggestion = $this->submit();
        $this->clock->modify('+1 hour');
        $rejected = $this->edits->reject($suggestion->id, 'rita', "Not sourced\r\nsee the talk page");

        self::assertEquals($suggestion->decided(SuggestionStatus::Rejected, 'rita', new DateTimeImmutable('2026-12-04 11:00:00'), "Not sourced\nsee the talk page"), $rejected);
        self::assertSame($rejected, $this->store->find($suggestion->id));
        self::assertEquals(new SuggestionRejected($suggestion->id, 'rita'), $this->events->events[1]);
    }

    public function testARejectionWithoutAReasonIsRefused(): void
    {
        $suggestion = $this->submit();

        try {
            $this->edits->reject($suggestion->id, 'rita', '  ');
            self::fail('A rejection without a reason was kept.');
        } catch (InvalidSuggestion) {
            self::assertTrue($this->edits->find($suggestion->id)->isPending());
        }

        $this->expectException(InvalidSuggestion::class);

        $this->edits->reject($suggestion->id, 'a@b.c', 'No');
    }

    public function testOnlyTheAuthorWithdraws(): void
    {
        $suggestion = $this->submit();

        try {
            $this->edits->withdraw($suggestion->id, 'rita');
            self::fail('Someone else withdrew the suggestion.');
        } catch (SuggestionRefused $suggestionRefused) {
            self::assertSame(SuggestionRefused::NOT_AUTHOR, $suggestionRefused->reason);
            self::assertSame('Only the author withdraws a suggestion.', $suggestionRefused->getMessage());
        }

        $this->clock->modify('+1 hour');
        $withdrawn = $this->edits->withdraw($suggestion->id, 'alice');

        self::assertEquals($suggestion->withdrawn(new DateTimeImmutable('2026-12-04 11:00:00')), $withdrawn);
        self::assertSame($withdrawn, $this->store->find($suggestion->id));
        self::assertEquals(new SuggestionWithdrawn($suggestion->id), $this->events->events[1]);
    }

    public function testTheQueueLeavesOutTheReviewersOwnAndWhatThePolicyRefuses(): void
    {
        $policy = new ListPolicy(reviewers: ['rita', 'bob'], refusedSubjects: ['secret:1']);
        $edits = new SuggestedEdits($this->store, $policy, $this->clock);
        $first = $edits->submit('alice', Target::of('a:1'), 'a', 'b', 'Why');
        $this->clock->modify('+1 second');
        $own = $edits->submit('bob', Target::of('a:2'), 'a', 'b', 'Why');
        $this->clock->modify('+1 second');
        $edits->submit('alice', Target::of('secret:1'), 'a', 'b', 'Why');
        $this->clock->modify('+1 second');
        $decided = $edits->submit('carol', Target::of('a:3'), 'a', 'b', 'Why');
        $edits->reject($decided->id, 'rita', 'No');
        $this->clock->modify('+1 second');
        $last = $edits->submit('carol', Target::of('a:4'), 'a', 'b', 'Why');

        self::assertSame([$first->id, $last->id], array_map(static fn (Suggestion $suggestion): string => $suggestion->id, $edits->queueOf('bob')));
        self::assertSame([$first->id, $own->id, $last->id], array_map(static fn (Suggestion $suggestion): string => $suggestion->id, $edits->queueOf('rita')));
        self::assertSame([$first->id], array_map(static fn (Suggestion $suggestion): string => $suggestion->id, $edits->queueOf('rita', 1)));
        self::assertSame([], $edits->queueOf('mallory'));
    }

    public function testTheQueueReadsTheStoreByPagesOfTwoHundred(): void
    {
        $store = new CountingStore();

        for ($index = 0; $index < 450; ++$index) {
            $store->save(new Suggestion(\sprintf('01A%04d', $index), Target::of('a:'.$index), 0 === $index % 2 ? 'rita' : 'alice', 'a', 'b', Tokenizer::Words, 'Why', new DateTimeImmutable()));
        }

        $edits = new SuggestedEdits($store, $this->policy, $this->clock);
        $queue = $edits->queueOf('rita', 200);

        self::assertCount(200, $queue);
        self::assertSame('01A0001', $queue[0]->id);
        self::assertSame('01A0399', $queue[199]->id);
        self::assertSame([[200, null], [200, '01A0199']], $store->pages);

        $store->pages = [];
        self::assertCount(200, $edits->queueOf('bob', 200));
        self::assertSame([[200, null]], $store->pages);

        $store->pages = [];
        $edits->queueOf('mallory');
        self::assertSame([[200, null], [200, '01A0199'], [200, '01A0399']], $store->pages);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedQueueLimits(): iterable
    {
        yield 'zero' => [0];
        yield 'past two hundred' => [201];
    }

    #[DataProvider('refusedQueueLimits')]
    public function testAQueueHoldsOneToTwoHundred(int $limit): void
    {
        $this->expectException(InvalidSuggestion::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('A queue holds 1 to 200 suggestions; got %d.', $limit));

        $this->edits->queueOf('rita', $limit);
    }

    public function testTheQueueOfAnInvalidMemberIsRefused(): void
    {
        $this->expectException(InvalidSuggestion::class);

        $this->edits->queueOf('a@b.c');
    }

    public function testErasingAMember(): void
    {
        $pending = $this->edits->submit('alice', Target::of('a:1'), 'a', 'b', 'Why');
        $rejected = $this->edits->submit('alice', Target::of('a:2'), 'a', 'b', 'Why');
        $this->edits->reject($rejected->id, 'rita', 'No');
        $withdrawn = $this->edits->submit('alice', Target::of('a:3'), 'a', 'b', 'Why');
        $this->edits->withdraw($withdrawn->id, 'alice');
        $accepted = $this->edits->submit('alice', Target::of('a:4'), 'a', 'b', 'Why');
        $this->edits->accept($accepted->id, 'rita', 'a');
        $partly = $this->edits->submit('alice', Target::of('a:5'), 'a.c', 'b.d', 'Why');
        $this->edits->accept($partly->id, 'bob', 'a.c', [0]);
        $reviewedByAlice = $this->edits->submit('carol', Target::of('a:6'), 'a', 'b', 'Why');
        $this->store->save($reviewedByAlice->decided(SuggestionStatus::Rejected, 'alice', new DateTimeImmutable(), 'No'));
        $other = $this->edits->submit('carol', Target::of('a:7'), 'a', 'b', 'Why');

        self::assertSame(6, $this->edits->erase('alice'));

        self::assertNull($this->store->find($pending->id));
        self::assertNull($this->store->find($rejected->id));
        self::assertNull($this->store->find($withdrawn->id));
        self::assertNull($this->store->find($accepted->id)?->author);
        self::assertSame('rita', $this->store->find($accepted->id)?->reviewer);
        self::assertEquals($partly->decided(SuggestionStatus::PartlyAccepted, 'bob', new DateTimeImmutable('2026-12-04 10:00:00'))->without('alice'), $this->store->find($partly->id));
        self::assertNull($this->store->find($reviewedByAlice->id)?->reviewer);
        self::assertSame('carol', $this->store->find($reviewedByAlice->id)?->author);
        self::assertSame($other, $this->store->find($other->id));
        self::assertSame(0, $this->edits->erase('alice'));

        self::assertSame(1, $this->edits->erase('rita'));
        self::assertNull($this->store->find($accepted->id)?->reviewer);
    }

    private function submit(): Suggestion
    {
        return $this->edits->submit('alice', Target::of('answer:42'), self::BASE, self::PROPOSED, 'Colour and animal');
    }
}
