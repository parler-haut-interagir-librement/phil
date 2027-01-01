<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Exception;
use Phil\AccountLifecycle\Contract\AccountSourceInterface;
use Phil\AccountLifecycle\Contract\DeactivatorInterface;
use Phil\AccountLifecycle\Contract\EraserInterface;
use Phil\AccountLifecycle\Contract\ExemptionRuleInterface;
use Phil\AccountLifecycle\Contract\LifecycleStateStoreInterface;
use Phil\AccountLifecycle\Contract\NoticeSenderInterface;
use Phil\AccountLifecycle\Event\AccountDeactivated;
use Phil\AccountLifecycle\Event\AccountErased;
use Phil\AccountLifecycle\Event\AccountReactivated;
use Phil\AccountLifecycle\Event\AccountWarned;
use Phil\AccountLifecycle\Event\ReminderSent;
use Phil\AccountLifecycle\Exception\InvalidPolicy;
use Phil\Ddd\Event\DomainEvent;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Carries out the decisions of the lifecycle on the application's accounts.
 *
 * Each action happens before its state is saved, at the revision it was read: a failure repeats the action on the next
 * run, it never skips it. `run()` looks at the due states, then at the inactive accounts, by pages of 100 on their
 * identifier, each account once and `$limit` at most; `process()` looks at one account, after a sign-in; `keepAlive()`
 * keeps the account a token names — called on POST, never on GET, which mail scanners follow.
 *
 * An event leaves once, after the action. A listener that fails undoes nothing: the logger records it, and the report
 * of a run names the account. Outside a run and without a logger, its exception reaches the caller.
 */
final readonly class LifecycleRunner
{
    public const int PAGE_SIZE = 100;

    public const int DEFAULT_LIMIT = 10_000;

    /** @var array<ExemptionRuleInterface> */
    private array $exemptions;

    /**
     * @param iterable<ExemptionRuleInterface> $exemptions
     */
    public function __construct(
        private Lifecycle $lifecycle,
        private AccountSourceInterface $accounts,
        private LifecycleStateStoreInterface $states,
        private NoticeSenderInterface $notices,
        private EraserInterface $eraser,
        private KeepAliveTokens $tokens,
        private ClockInterface $clock,
        private ?DeactivatorInterface $deactivator = null,
        iterable $exemptions = [],
        private ?EventDispatcherInterface $dispatcher = null,
        private ?LoggerInterface $logger = null,
    ) {
        if ($lifecycle->policy->deactivateBefore instanceof DateInterval && !$deactivator instanceof DeactivatorInterface) {
            throw InvalidPolicy::because('a policy that deactivates accounts needs a deactivator');
        }

        $this->exemptions = [...$exemptions];
    }

    /**
     * Looks at the due states, then at the inactive accounts, `$limit` accounts at most. An account whose action fails
     * is reported and left as it was, for the next run.
     *
     * @param positive-int $limit
     */
    public function run(int $limit = self::DEFAULT_LIMIT): RunReport
    {
        $now = $this->clock->now();
        $seen = [];
        $actions = [];
        $failures = [];
        $undelivered = [];
        $onUndelivered = static function (string $accountId, Exception $exception) use (&$undelivered): void {
            $undelivered[$accountId] = $exception::class;
        };

        $examine = function (string $accountId, ?AccountSnapshot $account, ?LifecycleState $state) use ($now, &$seen, &$actions, &$failures, $onUndelivered, $limit): bool {
            if (isset($seen[$accountId])) {
                return true;
            }

            if (\count($seen) >= $limit) {
                return false;
            }

            $seen[$accountId] = $accountId;

            try {
                $action = $this->examine($account, $state, $now, $onUndelivered)->action;
                $actions[$action->value] = ($actions[$action->value] ?? 0) + 1;
            } catch (Exception $exception) {
                $failures[$accountId] = $exception::class.': '.$exception->getMessage();
            }

            return true;
        };

        $complete = $this->pages(
            fn (?string $after): array => $this->states->due($now, $after, self::PAGE_SIZE),
            static fn (LifecycleState $state): string => $state->accountId,
            fn (LifecycleState $state): bool => $examine($state->accountId, $this->accounts->find($state->accountId), $state),
        ) && $this->pages(
            fn (?string $after): array => $this->accounts->inactiveSince($now->sub($this->lifecycle->policy->inactivity), $after, self::PAGE_SIZE),
            static fn (AccountSnapshot $account): string => $account->id,
            fn (AccountSnapshot $account): bool => $examine($account->id, $account, $this->states->find($account->id)),
        );

        return new RunReport(\count($seen), $actions, $failures, $complete, $undelivered);
    }

    /**
     * Looks at one account now — after a sign-in, activity reactivates a warned account at once.
     */
    public function process(string $accountId): Decision
    {
        return $this->examine($this->accounts->find($accountId), $this->states->find($accountId), $this->clock->now(), null);
    }

    /**
     * Keeps the account a keep-alive token names, as long as the warning it names stands and its erasure has not
     * started: true when the account was kept, false for a token that is not ours or whose warning is over — a link
     * followed twice keeps once.
     */
    public function keepAlive(string $token): bool
    {
        $claim = $this->tokens->verify($token);
        $state = $claim instanceof KeepAliveClaim ? $this->states->find($claim->accountId) : null;

        if (!$claim instanceof KeepAliveClaim || !$state instanceof LifecycleState || Stage::Erasing === $state->stage || $state->warnedAt->getTimestamp() !== $claim->warnedAt->getTimestamp()) {
            return false;
        }

        $now = $this->clock->now();

        // The activity first: if the state cannot be removed, the next decision reactivates the account all the same.
        $this->accounts->markActive($state->accountId, $now);
        $this->reactivate($state, true, $now, null);

        return true;
    }

    /**
     * Walks a paged list by its cursor until a short page, a page that does not move the cursor, or a refused item.
     *
     * @template T of object
     *
     * @param Closure(?string): list<T> $page
     * @param Closure(T): string        $cursor
     * @param Closure(T): bool          $visit
     */
    private function pages(Closure $page, Closure $cursor, Closure $visit): bool
    {
        $after = null;

        do {
            $items = $page($after);
            $before = $after;

            foreach ($items as $item) {
                if (!$visit($item)) {
                    return false;
                }

                $after = $cursor($item);
            }
        } while (self::PAGE_SIZE === \count($items) && $after !== $before);

        return true;
    }

    /**
     * @param (Closure(string, Exception): void)|null $onUndelivered
     */
    private function examine(?AccountSnapshot $account, ?LifecycleState $state, DateTimeImmutable $now, ?Closure $onUndelivered): Decision
    {
        if (!$account instanceof AccountSnapshot) {
            if (Stage::Erasing === $state?->stage) {
                // The eraser took the account, then failed: what it left is still to erase.
                return $this->erase($state, $now, $onUndelivered);
            }

            // The account left the application by another way: its state goes with it.
            if ($state instanceof LifecycleState) {
                $this->states->remove($state);
            }

            return new Decision(Action::None, null, null);
        }

        $decision = $this->lifecycle->decide($account, $state, $this->isExempt($account), $now);

        if (Action::Erase === $decision->action) {
            return $this->erase($decision->requireState(), $now, $onUndelivered);
        }

        match ($decision->action) {
            Action::None => $decision->state instanceof LifecycleState && $decision->state !== $state ? $this->states->save($decision->state) : null,
            Action::Warn, Action::Remind => $this->notify($account, $decision->requireState(), $decision->reminder, $now, $onUndelivered),
            Action::Deactivate => $this->deactivate($decision->requireState(), $now, $onUndelivered),
            Action::Reactivate => $this->reactivate($decision->requireState(), false, $now, $onUndelivered),
        };

        return $decision;
    }

    /**
     * @param (Closure(string, Exception): void)|null $onUndelivered
     */
    private function notify(AccountSnapshot $account, LifecycleState $state, ?int $reminder, DateTimeImmutable $now, ?Closure $onUndelivered): void
    {
        if (!$state->silent) {
            $this->notices->send(new Notice(
                null === $reminder ? NoticeKind::Warning : NoticeKind::Reminder,
                $account->id,
                $state->eraseAt,
                $state->deactivatedAt ?? $this->lifecycle->deactivateAt($state),
                $this->lifecycle->policy->eraseMode,
                $this->tokens->issue($account->id, $state->warnedAt),
                $account->verifiedContact,
                $reminder,
            ));
        }

        $this->states->save($state);
        $this->announce(null === $reminder
            ? new AccountWarned($account->id, $state->eraseAt, $state->silent, $now)
            : new ReminderSent($account->id, $reminder, $state->eraseAt, $now), $account->id, $onUndelivered);
    }

    /**
     * @param (Closure(string, Exception): void)|null $onUndelivered
     */
    private function deactivate(LifecycleState $state, DateTimeImmutable $now, ?Closure $onUndelivered): void
    {
        $this->deactivator($state)->deactivate($state->accountId);
        $this->states->save($state);
        $this->announce(new AccountDeactivated($state->accountId, $state->eraseAt, $now), $state->accountId, $onUndelivered);
    }

    /**
     * Erases the account once the right to is taken: the state saved as erasing, at the revision the decision read —
     * a reactivation since then makes it stale, and none can remove it after. The account is then read again, so that
     * activity recorded before the claim releases it; the decision that follows is returned.
     *
     * @param (Closure(string, Exception): void)|null $onUndelivered
     */
    private function erase(LifecycleState $state, DateTimeImmutable $now, ?Closure $onUndelivered): Decision
    {
        if (Stage::Erasing !== $state->stage) {
            $claimed = $this->states->save($state->erasing());
            $account = $this->accounts->find($state->accountId);

            if (!$account instanceof AccountSnapshot || Action::Erase !== $this->lifecycle->decide($account, $state, $this->isExempt($account), $now)->action) {
                return $this->examine($account, $this->states->save($state->atRevision($claimed->revision)), $now, $onUndelivered);
            }

            $state = $claimed;
        }

        $mode = $this->lifecycle->policy->eraseMode;

        $this->eraser->erase($state->accountId, $mode);
        $this->states->remove($state);
        $this->announce(new AccountErased($state->accountId, $mode, $now), $state->accountId, $onUndelivered);

        return new Decision(Action::Erase, $state, null);
    }

    /**
     * @param (Closure(string, Exception): void)|null $onUndelivered
     */
    private function reactivate(LifecycleState $state, bool $keptAlive, DateTimeImmutable $now, ?Closure $onUndelivered): void
    {
        $wasDeactivated = Stage::Deactivated === $state->stage;

        if ($wasDeactivated) {
            $this->deactivator($state)->reactivate($state->accountId);
        }

        $this->states->remove($state);
        $this->announce(new AccountReactivated($state->accountId, $wasDeactivated, $keptAlive, $now), $state->accountId, $onUndelivered);
    }

    /**
     * @param (Closure(string, Exception): void)|null $onUndelivered where a run gathers what a listener failed to
     *                                                               take; null outside a run
     */
    private function announce(DomainEvent $event, string $accountId, ?Closure $onUndelivered): void
    {
        try {
            $this->dispatcher?->dispatch($event);
        } catch (Exception $exception) {
            if (!$onUndelivered instanceof Closure && !$this->logger instanceof LoggerInterface) {
                throw $exception;
            }

            // The class alone: the message of a listener may quote an address.
            $this->logger?->error('A listener failed on an event of the account lifecycle; the action stands.', [
                'account' => $accountId,
                'event' => $event::class,
                'error' => $exception::class,
            ]);
            $onUndelivered?->__invoke($accountId, $exception);
        }
    }

    /**
     * The deactivator, which the constructor demands of a policy that deactivates; a state left deactivated by an
     * earlier policy cannot be reactivated without one.
     */
    private function deactivator(LifecycleState $state): DeactivatorInterface
    {
        return $this->deactivator ?? throw InvalidPolicy::because(\sprintf('account "%s" is deactivated and no deactivator can reactivate it', $state->accountId));
    }

    private function isExempt(AccountSnapshot $account): bool
    {
        return array_any($this->exemptions, static fn (ExemptionRuleInterface $exemption): bool => $exemption->exempts($account));
    }
}
