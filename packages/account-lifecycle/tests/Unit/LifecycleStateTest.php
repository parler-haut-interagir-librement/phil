<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use Closure;
use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\InvalidAccount;
use Phil\AccountLifecycle\LifecycleState;
use Phil\AccountLifecycle\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LifecycleState::class)]
final class LifecycleStateTest extends TestCase
{
    public function testAStateKeepsWhatItWasGiven(): void
    {
        $warned = new DateTimeImmutable('2026-01-01');
        $erase = new DateTimeImmutable('2026-03-02');
        $deactivated = new DateTimeImmutable('2026-02-01');
        $state = new LifecycleState('a', Stage::Deactivated, $warned, $erase, $erase, 8, true, $deactivated, 3);

        $saved = $state->atRevision(4);

        self::assertSame(4, $saved->revision);
        self::assertSame([$state->accountId, $state->stage, $state->warnedAt, $state->eraseAt, $state->nextCheckAt, $state->remindersSent, $state->silent, $state->deactivatedAt], [$saved->accountId, $saved->stage, $saved->warnedAt, $saved->eraseAt, $saved->nextCheckAt, $saved->remindersSent, $saved->silent, $saved->deactivatedAt]);
        self::assertSame(3, $state->revision);
    }

    public function testAnErasingStateKeepsTheDeactivationOfTheStageItLeft(): void
    {
        $warned = new DateTimeImmutable('2026-01-01');
        $erase = new DateTimeImmutable('2026-03-02');
        $deactivated = new LifecycleState('a', Stage::Deactivated, $warned, $erase, $erase, 2, true, new DateTimeImmutable('2026-02-01'), 3);

        $erasing = $deactivated->erasing();

        self::assertSame(Stage::Erasing, $erasing->stage);
        self::assertSame([$deactivated->accountId, $deactivated->warnedAt, $deactivated->eraseAt, $deactivated->nextCheckAt, $deactivated->remindersSent, $deactivated->silent, $deactivated->deactivatedAt, $deactivated->revision], [$erasing->accountId, $erasing->warnedAt, $erasing->eraseAt, $erasing->nextCheckAt, $erasing->remindersSent, $erasing->silent, $erasing->deactivatedAt, $erasing->revision]);
        self::assertNull(new LifecycleState('a', Stage::Warned, $warned, $erase, $erase)->erasing()->deactivatedAt);
    }

    public function testAStateStartsWithNoReminderNotSilentAndNeverSaved(): void
    {
        $state = new LifecycleState('a', Stage::Warned, new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-03-02'), new DateTimeImmutable('2026-02-01'));

        self::assertSame(0, $state->remindersSent);
        self::assertFalse($state->silent);
        self::assertNull($state->deactivatedAt);
        self::assertSame(0, $state->revision);
    }

    public function testTheNextLookMayBeTheWarningItself(): void
    {
        $warned = new DateTimeImmutable('2026-01-01');

        self::assertSame($warned, new LifecycleState('a', Stage::Warned, $warned, new DateTimeImmutable('2026-01-02'), $warned)->nextCheckAt);
    }

    /**
     * @return iterable<string, array{Closure(): LifecycleState, string}>
     */
    public static function invalidStates(): iterable
    {
        $warned = new DateTimeImmutable('2026-01-01');
        $erase = new DateTimeImmutable('2026-03-02');

        yield 'erased at the warning' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Warned, $warned, $warned, $warned), 'the erasure of account "a" falls after its warning'];
        yield 'looked at after the erasure' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Warned, $warned, $erase, $erase->modify('+1 second')), 'account "a" is looked at again by its erasure at the latest'];
        yield 'negative reminders' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Warned, $warned, $erase, $erase, -1), 'account "a" handled -1 reminders; a state counts 0 to 8'];
        yield 'nine reminders' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Warned, $warned, $erase, $erase, 9), 'account "a" handled 9 reminders; a state counts 0 to 8'];
        yield 'deactivated without a moment' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Deactivated, $warned, $erase, $erase), 'account "a" has a deactivation moment exactly when it is deactivated'];
        yield 'warned with a deactivation' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Warned, $warned, $erase, $erase, deactivatedAt: $warned), 'account "a" has a deactivation moment exactly when it is deactivated'];
        yield 'negative revision' => [static fn (): LifecycleState => new LifecycleState('a', Stage::Warned, $warned, $erase, $erase, revision: -1), 'the revision of account "a" is at least 0'];
        yield 'empty identifier' => [static fn (): LifecycleState => new LifecycleState('', Stage::Warned, $warned, $erase, $erase), 'an account identifier holds 1 to 255 bytes'];
    }

    /**
     * @param Closure(): LifecycleState $state
     */
    #[DataProvider('invalidStates')]
    public function testAnInvalidStateIsRefused(Closure $state, string $message): void
    {
        $this->expectException(InvalidAccount::class);
        $this->expectExceptionMessageIsOrContains('Invalid account: '.$message);
        $state();
    }
}
