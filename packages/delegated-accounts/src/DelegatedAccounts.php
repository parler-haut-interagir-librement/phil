<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

use DateTimeImmutable;
use Phil\DelegatedAccounts\Contract\ActingStore;
use Phil\DelegatedAccounts\Contract\DelegationStore;
use Phil\DelegatedAccounts\Contract\Minors;
use Phil\DelegatedAccounts\Contract\SwitchListener;
use Phil\DelegatedAccounts\Exception\DelegationRefused;
use Phil\DelegatedAccounts\Exception\InvalidDelegation;
use Phil\DelegatedAccounts\Exception\SwitchRefused;

/**
 * Grants and revokes delegations, switches a session from one account to another, and answers who may act for whom
 * at a moment — what an identity provider asks before it names an actor in the `act` claim.
 *
 * Every answer is computed from the stores at the moment given: nothing is cached, so a delegation revoked or a right
 * withdrawn counts at the next call. The library reads no clock; the application gives the moment.
 */
final readonly class DelegatedAccounts
{
    /** The limit of the `act` claim chain of phil/identity-provider-bundle. */
    public const int MAX_CHAIN_LIMIT = 5;

    /** The right to sign in as the subject elsewhere, through an identity provider whose tokens carry no other right. */
    public const string SIGN_IN_RIGHT = 'identity.sign-in';

    /** Rights a delegate holds only when the grant names them, never by default: paying, erasing the account, signing in as its holder. */
    public const array WITHHELD_RIGHTS = ['account.erase', self::SIGN_IN_RIGHT, 'payment'];

    /** @var list<string> */
    private array $withheldRights;

    /**
     * @param int           $chainLimit     how many accounts a session may act through, one after the other
     * @param ?list<string> $withheldRights rights left out of a default grant; null keeps WITHHELD_RIGHTS
     *
     * @throws InvalidDelegation when the chain limit is outside 1 to 5, or a withheld right breaks its rule
     */
    public function __construct(
        private DelegationStore $delegations,
        private ActingStore $sessions,
        private Minors $minors = new NoMinors(),
        private ?SwitchListener $listener = null,
        private int $chainLimit = 1,
        ?array $withheldRights = null,
    ) {
        if ($chainLimit < 1 || $chainLimit > self::MAX_CHAIN_LIMIT) {
            throw InvalidDelegation::because(\sprintf('the chain limit must be between 1 and %d', self::MAX_CHAIN_LIMIT));
        }

        $this->withheldRights = Rights::normalize($withheldRights ?? self::WITHHELD_RIGHTS);
    }

    /**
     * The rights a grantor may hand over by default: those they hold, minus the withheld ones.
     *
     * @param list<string> $grantorRights
     *
     * @return list<string>
     */
    public function defaultRights(array $grantorRights): array
    {
        return array_values(array_diff(Rights::normalize($grantorRights), $this->withheldRights));
    }

    /**
     * Grants a delegation and keeps it. The application checks first that the grantor may decide over the subject's
     * account: only the rights given here tell the two apart.
     *
     * @param list<string> $grantorRights the rights the grantor holds over the subject's account, from the application
     *
     * @throws DelegationRefused when the delegation names no right, the grantor lacks one of its rights, a withheld
     *                           right is not allowed, or a guardian's subject is not known to be a minor at the start
     * @throws InvalidDelegation when the id is taken, or the delegation breaks a rule of its form
     */
    public function grant(Delegation $delegation, array $grantorRights, bool $allowWithheldRights = false): Delegation
    {
        if ($this->delegations->get($delegation->id) instanceof Delegation) {
            throw InvalidDelegation::because(\sprintf('the id "%s" is taken', $delegation->id));
        }

        if ([] === $delegation->rights) {
            throw DelegationRefused::because('it names no right');
        }

        $missing = Rights::missing($delegation->rights, Rights::normalize($grantorRights));

        if ([] !== $missing) {
            throw DelegationRefused::missingRights($missing);
        }

        if (!$allowWithheldRights && [] !== array_intersect($delegation->rights, $this->withheldRights)) {
            throw DelegationRefused::because(\sprintf('%s are granted only when asked for', implode(', ', $this->withheldRights)));
        }

        if (DelegationKind::Guardian === $delegation->kind && true !== $this->minors->isMinor($delegation->subjectId, $delegation->startsAt)) {
            throw DelegationRefused::because('a guardian manages only the account of a minor');
        }

        $this->delegations->save($delegation);

        return $delegation;
    }

    /**
     * Revokes a delegation; the earlier of two revocations wins, so that one planned for later can be brought forward.
     * The library reads no clock: a moment before a past revocation replaces it too. Sessions acting through the
     * delegation fall back on the next call.
     *
     * @throws InvalidDelegation when no delegation has that id
     */
    public function revoke(string $id, string $by, DateTimeImmutable $at): Delegation
    {
        $delegation = $this->delegations->get($id) ?? throw InvalidDelegation::because(\sprintf('no delegation has the id "%s"', $id));
        $revoked = $delegation->revoked($by, $at);
        $this->delegations->save($revoked);

        return $revoked;
    }

    /**
     * Ends the guardians' delegations over an account whose holder is no longer a minor: the account stays theirs,
     * with its data, and the adults who managed it no longer act for it.
     *
     * @return list<Delegation> the delegations ended
     */
    public function handOver(string $subjectId, DateTimeImmutable $at): array
    {
        if (false !== $this->minors->isMinor($subjectId, $at)) {
            return [];
        }

        $ended = [];

        foreach ($this->delegations->ofSubject($subjectId) as $delegation) {
            $running = !\in_array($delegation->status($at), [DelegationStatus::Expired, DelegationStatus::Revoked], true);

            if (DelegationKind::Guardian === $delegation->kind && $running) {
                $ended[] = $this->revoke($delegation->id, $subjectId, $at);
            }
        }

        return $ended;
    }

    /**
     * Whether the actor may act for the subject at that moment, whatever the right and the context: enough to switch a
     * session here, where `may()` checks each action. An identity provider asks `may()` with `SIGN_IN_RIGHT` instead.
     */
    public function allows(string $actorId, string $subjectId, DateTimeImmutable $at): bool
    {
        return [] !== $this->holding($actorId, $subjectId, $at);
    }

    /**
     * Whether the actor may do this exact right for the subject at that moment, within that context when the
     * delegation names one. Check it when acting, not when showing the action.
     */
    public function may(string $actorId, string $subjectId, string $right, DateTimeImmutable $at, ?string $context = null): bool
    {
        return array_any($this->holding($actorId, $subjectId, $at), static fn (Delegation $delegation): bool => $delegation->grants($right) && (null === $delegation->context || $delegation->context === $context));
    }

    /**
     * The rights the actor holds over the subject at that moment, sorted, for showing what they may do.
     *
     * @return list<string>
     */
    public function rightsOf(string $actorId, string $subjectId, DateTimeImmutable $at): array
    {
        $rights = [];

        foreach ($this->holding($actorId, $subjectId, $at) as $delegation) {
            $rights = [...$rights, ...$delegation->rights];
        }

        return Rights::normalize($rights);
    }

    /**
     * The accounts the person acts for in the session, as phil/identity-provider-bundle's `Delegations::actingFor()`
     * asks: empty when they act for themself, when the session is unknown, or when it belongs to another account.
     *
     * @return list<string>
     */
    public function actingFor(string $accountId, ?string $sessionId): array
    {
        if (null === $sessionId) {
            return [];
        }

        $chain = $this->sessions->load($sessionId);

        return $chain instanceof ActingChain && $chain->signedInAccountId === $accountId ? $chain->accounts : [];
    }

    /**
     * The account the session acts as at that moment. When a link of its chain no longer holds, the session goes back
     * to the signed-in account, and the listener is told.
     */
    public function actingAs(string $sessionId, string $signedInAccountId, DateTimeImmutable $at): string
    {
        $chain = $this->chainOf($sessionId, $signedInAccountId);

        foreach ($chain->links() as [$actor, $subject]) {
            if (!$this->allows($actor, $subject, $at)) {
                $this->sessions->forget($sessionId);
                $this->listener?->switched($sessionId, $chain->current(), $signedInAccountId);

                return $signedInAccountId;
            }
        }

        return $chain->current();
    }

    /**
     * Switches the session to an account the current one may act for at that moment.
     *
     * @throws SwitchRefused when no delegation allows it, the account is already in the chain, or the chain is full
     */
    public function switchTo(string $sessionId, string $signedInAccountId, string $accountId, DateTimeImmutable $at): ActingChain
    {
        $current = $this->actingAs($sessionId, $signedInAccountId, $at);
        $chain = $this->chainOf($sessionId, $signedInAccountId);

        if ($accountId === $signedInAccountId || \in_array($accountId, $chain->accounts, true)) {
            throw SwitchRefused::because('the account is already in the chain');
        }

        if (\count($chain->accounts) >= $this->chainLimit) {
            throw SwitchRefused::because(\sprintf('a session acts through %d account(s) at most', $this->chainLimit));
        }

        if (!$this->allows($current, $accountId, $at)) {
            throw SwitchRefused::because('no delegation allows it at this moment');
        }

        $switched = new ActingChain($sessionId, $signedInAccountId, [...$chain->accounts, $accountId]);
        $this->sessions->save($switched);
        $this->listener?->switched($sessionId, $current, $accountId);

        return $switched;
    }

    /**
     * Steps the session back to the account it acted as before the last switch.
     */
    public function switchBack(string $sessionId, string $signedInAccountId): ActingChain
    {
        $chain = $this->chainOf($sessionId, $signedInAccountId);

        if ([] === $chain->accounts) {
            return $chain;
        }

        $back = new ActingChain($sessionId, $signedInAccountId, \array_slice($chain->accounts, 0, -1));

        if ([] === $back->accounts) {
            $this->sessions->forget($sessionId);
        } else {
            $this->sessions->save($back);
        }

        $this->listener?->switched($sessionId, $chain->current(), $back->current());

        return $back;
    }

    /**
     * The delegations that hold during the shift `[$from, $until)` and stop before it ends, soonest first, within a
     * context when one is given: who to relieve before their access ends.
     *
     * @return list<Delegation>
     */
    public function endingDuring(DateTimeImmutable $from, DateTimeImmutable $until, ?string $context = null): array
    {
        $ending = array_filter(
            $this->delegations->endingBetween($from, $until),
            static fn (Delegation $delegation): bool => $delegation->endsDuring($from, $until)
                && (null === $context || $delegation->context === $context),
        );
        usort($ending, static fn (Delegation $a, Delegation $b): int => $a->effectiveEnd() <=> $b->effectiveEnd());

        return $ending;
    }

    /**
     * The delegations over the account that ended — expired or revoked — by that moment, latest first.
     *
     * @return list<Delegation>
     */
    public function history(string $subjectId, DateTimeImmutable $at): array
    {
        $ended = array_filter(
            $this->delegations->ofSubject($subjectId),
            static fn (Delegation $delegation): bool => \in_array($delegation->status($at), [DelegationStatus::Expired, DelegationStatus::Revoked], true),
        );
        usort($ended, static fn (Delegation $a, Delegation $b): int => $b->effectiveEnd() <=> $a->effectiveEnd());

        return $ended;
    }

    /**
     * The accounts are compared again: a database may match names that differ only by case or accent.
     *
     * @return array<int, Delegation>
     */
    private function holding(string $actorId, string $subjectId, DateTimeImmutable $at): array
    {
        return array_filter(
            $this->delegations->ofActor($actorId),
            fn (Delegation $delegation): bool => $delegation->actorId === $actorId
                && $delegation->subjectId === $subjectId
                && [] !== $delegation->rights
                && $delegation->holdsAt($at)
                && (DelegationKind::Guardian !== $delegation->kind || true === $this->minors->isMinor($subjectId, $at)),
        );
    }

    private function chainOf(string $sessionId, string $signedInAccountId): ActingChain
    {
        $chain = $this->sessions->load($sessionId);

        return $chain instanceof ActingChain && $chain->signedInAccountId === $signedInAccountId
            ? $chain
            : new ActingChain($sessionId, $signedInAccountId, []);
    }
}
