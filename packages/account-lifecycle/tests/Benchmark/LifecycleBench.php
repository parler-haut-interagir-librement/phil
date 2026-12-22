<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Benchmark;

use DateInterval;
use DateTimeImmutable;
use Phil\AccountLifecycle\AccountSnapshot;
use Phil\AccountLifecycle\KeepAliveTokens;
use Phil\AccountLifecycle\Lifecycle;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\LifecycleState;
use Phil\AccountLifecycle\Stage;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;

/**
 * The work of a sign-in and of a run: the decision on an active account, on an account warned under a policy of 8
 * reminders, and the verification of a keep-alive token signed under the last of 32 keys.
 */
#[Groups('account-lifecycle')]
final readonly class LifecycleBench
{
    private Lifecycle $lifecycle;

    private Lifecycle $eightReminders;

    private AccountSnapshot $active;

    private AccountSnapshot $inactive;

    private LifecycleState $warned;

    private DateTimeImmutable $now;

    private KeepAliveTokens $tokens;

    private string $token;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2027-01-20T10:00:00+00:00');
        $this->lifecycle = new Lifecycle();
        $this->eightReminders = new Lifecycle(new LifecyclePolicy(
            reminders: array_map(static fn (int $days): DateInterval => new DateInterval('P'.$days.'D'), [50, 40, 30, 20, 10, 5, 2, 1]),
            deactivateBefore: new DateInterval('P3D'),
        ));
        $this->active = new AccountSnapshot('member-1', new DateTimeImmutable('2026-11-30T10:00:00+00:00'), true);
        $this->inactive = new AccountSnapshot('member-2', new DateTimeImmutable('2024-01-01T00:00:00+00:00'), true);
        $this->warned = new LifecycleState('member-2', Stage::Warned, new DateTimeImmutable('2026-12-04T10:00:00+00:00'), new DateTimeImmutable('2027-02-02T10:00:00+00:00'), new DateTimeImmutable('2026-12-14T10:00:00+00:00'), 3);

        $keys = array_map(static fn (int $i): string => str_pad('key-'.$i, 32, '#'), range(1, 32));
        $this->tokens = new KeepAliveTokens($keys);
        $this->token = new KeepAliveTokens([$keys[31]])->issue('member-2', $this->warned->warnedAt);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchDecideAnActiveAccount(): void
    {
        $this->lifecycle->decide($this->active, null, false, $this->now);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchDecideAWarnedAccountWithEightReminders(): void
    {
        $this->eightReminders->decide($this->inactive, $this->warned, false, $this->now);
    }

    #[Revs(200)]
    #[Iterations(5)]
    public function benchVerifyATokenUnderTheLastOf32Keys(): void
    {
        $this->tokens->verify($this->token);
    }
}
