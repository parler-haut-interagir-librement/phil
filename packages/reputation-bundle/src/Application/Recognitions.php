<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Closure;
use Phil\Reputation\Contract\ReputationStoreInterface;
use Phil\Reputation\Exception\SelfRecognitionRefused;
use Phil\Reputation\Reputation;
use Phil\Reputation\ReputationChange;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Contract\LedgerTransactionInterface;
use Phil\ReputationBundle\Application\Contract\MemberLocksInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Every change of the ledger, as the application makes it: phil/reputation under a lock per member, in one
 * transaction, its events dispatched once the change is committed.
 *
 * Inside a transaction of the application, the lock is released and the events leave before that transaction commits:
 * call it after the commit, where serial votes and listeners matter.
 */
final readonly class Recognitions
{
    public function __construct(
        private ReputationRules $rules,
        private ReputationStoreInterface $store,
        private ClockInterface $clock,
        private MemberLocksInterface $locks,
        private LedgerTransactionInterface $transaction,
        private Standings $standings,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Records that a peer recognized the member's contribution, once per peer, kind and subject. The application checks
     * first that the peer may see the contribution and that the member is its author.
     *
     * @throws SelfRecognitionRefused when the peer is the member
     */
    public function recognize(string $kind, string $by, string $member, string $subject): ?ReputationChange
    {
        return $this->change($member, static fn (Reputation $reputation): ?ReputationChange => $reputation->recognize($kind, $by, $member, $subject));
    }

    /**
     * Withdraws a peer's recognition, and exactly what it gave.
     */
    public function retract(string $kind, string $by, string $member, string $subject): ?ReputationChange
    {
        return $this->change($member, static fn (Reputation $reputation): ?ReputationChange => $reputation->retract($kind, $by, $member, $subject));
    }

    /**
     * Corrects the member's reputation by hand, with a reason the member reads. The application checks the moderator's
     * right first, as the page of the bundle does.
     * @param ?string $once a key of the form that asks for it: the same correction sent twice under it is recorded once
     *
     *
     * @throws SelfRecognitionRefused when the moderator is the member
     */
    public function correct(string $member, int $points, string $by, string $reason, ?string $once = null): ?ReputationChange
    {
        return $this->change($member, static fn (Reputation $reputation): ?ReputationChange => $reputation->correct($member, $points, $by, Reason::read($reason), $once));
    }

    /**
     * Records a private signal to the author, worth no points.
     *
     * @throws SelfRecognitionRefused when the peer is the member
     */
    public function markNotHelpful(string $by, string $member, string $subject): void
    {
        $this->change($member, static function (Reputation $reputation) use ($by, $member, $subject): null {
            $reputation->markNotHelpful($by, $member, $subject);

            return null;
        });
    }

    public function withdrawNotHelpful(string $by, string $member, string $subject): void
    {
        $this->change($member, static function (Reputation $reputation) use ($by, $member, $subject): null {
            $reputation->withdrawNotHelpful($by, $member, $subject);

            return null;
        });
    }

    /**
     * Forgets a member whose account is erased: their ledger, and everything they gave others.
     *
     * @return list<ReputationChange> the changes of the members they had recognized
     */
    public function forget(string $member): array
    {
        [$changes] = $this->change($member, function (Reputation $reputation) use ($member): array {
            $recognized = $this->store->membersRecognizedBy($member);
            $changes = $reputation->forgetVoter($member);
            $reputation->forgetMember($member);

            return [$changes, $recognized];
        }, function (array $done): void {
            // What they earned today may have moved without their points, and then no event says so.
            foreach ($done[1] as $peer) {
                $this->standings->forget($peer);
            }
        });

        return $changes;
    }

    /**
     * @template T
     *
     * @param Closure(Reputation): T  $work
     * @param (Closure(T): void)|null $committed what is left to do before the events leave
     *
     * @return T
     */
    private function change(string $member, Closure $work, ?Closure $committed = null): mixed
    {
        $events = new EventBuffer();
        $reputation = new Reputation($this->rules, $this->store, $this->clock, $events);
        $result = $this->locks->synchronized($member, fn (): mixed => $this->transaction->run(static fn (): mixed => $work($reputation)));

        $this->standings->forget($member);
        $committed?->__invoke($result);
        $events->releaseTo($this->events);

        return $result;
    }
}
