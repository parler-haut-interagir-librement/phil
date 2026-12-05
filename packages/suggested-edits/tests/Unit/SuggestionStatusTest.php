<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit;

use Phil\SuggestedEdits\SuggestionStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SuggestionStatus::class)]
final class SuggestionStatusTest extends TestCase
{
    public function testOnlyPendingWaits(): void
    {
        self::assertSame([SuggestionStatus::Pending], array_values(array_filter(SuggestionStatus::cases(), static fn (SuggestionStatus $status): bool => $status->isPending())));
    }

    public function testAcceptedWholeOrInPart(): void
    {
        self::assertSame([SuggestionStatus::Accepted, SuggestionStatus::PartlyAccepted], array_values(array_filter(SuggestionStatus::cases(), static fn (SuggestionStatus $status): bool => $status->isAccepted())));
    }

    public function testTheStoredValues(): void
    {
        self::assertSame(['pending', 'accepted', 'partly_accepted', 'rejected', 'withdrawn'], array_map(static fn (SuggestionStatus $status): string => $status->value, SuggestionStatus::cases()));
    }
}
