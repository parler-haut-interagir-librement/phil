<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use DateTimeImmutable;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PinKind;
use Phil\TrustLevels\TrustState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Pin::class)]
#[CoversClass(PinKind::class)]
#[CoversClass(TrustState::class)]
final class PinTest extends TestCase
{
    public function testAPinKeepsWhoSetItAndWhy(): void
    {
        $at = new DateTimeImmutable('2026-12-01');
        $pin = new Pin(PinKind::Granted, 'leader', 'moderator-1', 'Runs the study group', $at);
        $state = new TrustState('member-1', 'leader', $at, null, $pin);

        self::assertSame(PinKind::Granted, $pin->kind);
        self::assertSame('leader', $pin->level);
        self::assertSame('moderator-1', $pin->by);
        self::assertSame('Runs the study group', $pin->reason);
        self::assertSame($at, $pin->at);
        self::assertSame('member-1', $state->member);
        self::assertSame('leader', $state->level);
        self::assertSame($at, $state->since);
        self::assertNull($state->failingSince);
        self::assertSame($pin, $state->pin);
    }

    public function testEachValueIsChecked(): void
    {
        $at = new DateTimeImmutable('2026-12-01');
        $refusals = 0;

        foreach ([
            static fn (): Pin => new Pin(PinKind::Restricted, 'Leader', 'moderator-1', 'Spam', $at),
            static fn (): Pin => new Pin(PinKind::Restricted, 'leader', 'mod@example.org', 'Spam', $at),
            static fn (): Pin => new Pin(PinKind::Restricted, 'leader', 'moderator-1', ' ', $at),
            static fn (): TrustState => new TrustState('', 'basic', $at),
            static fn (): TrustState => new TrustState('member-1', 'Basic', $at),
        ] as $build) {
            try {
                $build();
            } catch (InvalidTrustLevel) {
                ++$refusals;
            }
        }

        self::assertSame(5, $refusals);
    }
}
