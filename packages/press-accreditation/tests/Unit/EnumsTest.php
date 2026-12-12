<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use Phil\PressAccreditation\Medium;
use Phil\PressAccreditation\Reason;
use Phil\PressAccreditation\Role;
use Phil\PressAccreditation\Status;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Medium::class)]
final class EnumsTest extends TestCase
{
    public function testMediaAreKeptOnceInTheOrderOfTheCases(): void
    {
        self::assertSame([Medium::Print, Medium::Podcast], Medium::sorted([Medium::Podcast, Medium::Print, Medium::Podcast]));
        self::assertSame([], Medium::sorted([]));
    }

    public function testTheValuesAreThoseTheStoredFormWrites(): void
    {
        self::assertSame(['reporter', 'photographer', 'videographer', 'audio', 'creator'], array_map(static fn (Role $role): string => $role->value, Role::cases()));
        self::assertSame(['print', 'online', 'radio', 'television', 'podcast', 'video'], array_map(static fn (Medium $medium): string => $medium->value, Medium::cases()));
        self::assertSame(['pending', 'approved', 'refused', 'withdrawn', 'cancelled'], array_map(static fn (Status $status): string => $status->value, Status::cases()));
        self::assertSame(['no-proof', 'outside-scope', 'capacity', 'late', 'duplicate', 'false-information', 'conduct', 'badge-misuse'], array_map(static fn (Reason $reason): string => $reason->value, Reason::cases()));
    }
}
