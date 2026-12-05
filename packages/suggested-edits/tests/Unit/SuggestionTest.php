<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use DateTimeImmutable;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\SuggestionStatus;
use Phil\SuggestedEdits\Target;
use Phil\TextDiff\Tokenizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Suggestion::class)]
final class SuggestionTest extends TestCase
{
    public function testANewSuggestionWaits(): void
    {
        $suggestion = $this->suggestion();

        self::assertTrue($suggestion->isPending());
        self::assertSame(SuggestionStatus::Pending, $suggestion->status);
        self::assertNull($suggestion->reviewer);
        self::assertNull($suggestion->decidedAt);
        self::assertNull($suggestion->reason);
    }

    public function testADecisionKeepsWhatTheAuthorWrote(): void
    {
        $at = new DateTimeImmutable('2026-12-04 11:00:00');
        $decided = $this->suggestion()->decided(SuggestionStatus::Rejected, 'rita', $at, 'Not sourced');

        self::assertEquals(new Suggestion('01J', Target::of('answer:1', 'b1'), 'alice', 'base', 'proposed', Tokenizer::Lines, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'), SuggestionStatus::Rejected, 'rita', $at, 'Not sourced'), $decided);
        self::assertFalse($decided->isPending());
    }

    public function testAWithdrawalHasNoReviewer(): void
    {
        $at = new DateTimeImmutable('2026-12-04 11:00:00');
        $withdrawn = $this->suggestion()->withdrawn($at);

        self::assertEquals(new Suggestion('01J', Target::of('answer:1', 'b1'), 'alice', 'base', 'proposed', Tokenizer::Lines, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'), SuggestionStatus::Withdrawn, null, $at), $withdrawn);
    }

    public function testAMemberIsRemovedAsAuthorOrAsReviewer(): void
    {
        $at = new DateTimeImmutable('2026-12-04 11:00:00');
        $decided = $this->suggestion()->decided(SuggestionStatus::Accepted, 'rita', $at);

        self::assertEquals(new Suggestion('01J', Target::of('answer:1', 'b1'), null, 'base', 'proposed', Tokenizer::Lines, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'), SuggestionStatus::Accepted, 'rita', $at), $decided->without('alice'));
        self::assertEquals(new Suggestion('01J', Target::of('answer:1', 'b1'), 'alice', 'base', 'proposed', Tokenizer::Lines, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'), SuggestionStatus::Accepted, null, $at), $decided->without('rita'));
        self::assertEquals($decided, $decided->without('someone'));
    }

    private function suggestion(): Suggestion
    {
        return new Suggestion('01J', Target::of('answer:1', 'b1'), 'alice', 'base', 'proposed', Tokenizer::Lines, 'Why', new DateTimeImmutable('2026-12-04 10:00:00'));
    }
}
