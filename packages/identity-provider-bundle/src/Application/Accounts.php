<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use Closure;
use DateTimeImmutable;
use Phil\Ddd\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Application\Contract\AccountIdGenerator;
use Phil\IdentityProviderBundle\Application\Contract\AddressCanonicalizer;
use Phil\IdentityProviderBundle\Application\Contract\AfterResponse;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\Identifier\UlidAccountIdGenerator;
use Phil\IdentityProviderBundle\Application\Oidc\GrantRevocation;
use Phil\IdentityProviderBundle\Domain\Account\AccountState;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Security\LockoutPolicy;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Accounts: registration, the address and its verification, the name, the password — hashed with Argon2id by the
 * password hasher of Symfony Security, checked by `PasswordRules` —, failed sign-ins and the lock they lead to.
 *
 * Registration with an address already known — or with another spelling of it, one of the same canonical form —
 * creates nothing and says nothing different: the page answers the same, in the same time — the password is hashed
 * all the same —, and an event lets the application warn the owner of the address, so that the form does not tell who
 * has an account. With `AfterResponse`, that event and the one of a new account — and what an application sends from
 * them — wait until the response is out; so does all of a registration from the form but its checks
 * (`registerAfterResponse()`), the row of a new account included. The identifier of a new account comes from the
 * `AccountIdGenerator`.
 *
 * A change of the sign-in address waits until the link sent to the new one is followed: the account signs in, and
 * receives its links, at the former address until then, so that a typo never becomes the address of the account.
 *
 * Only an active account signs in: a change of state away from `active` closes its sessions.
 *
 * A new password drops the change of address that waits, and closes the account's other sessions and the tokens issued
 * in them; a reset closes them all, and revokes every token, those issued in no session included. A reset that proves the address for the first time also removes what `SignInMethods`
 * names and the phone number, since someone else may have registered the address and added them. A reset
 * link is used once: its password is set only while the account still has the password the link was signed over,
 * read again under a lock of its row. Failed sign-ins are counted the same way, so that two at once count twice.
 */
final readonly class Accounts
{
    public function __construct(
        private AccountRepository $accounts,
        private UserPasswordHasherInterface $hasher,
        private PasswordRules $rules,
        private Journal $journal,
        private ClockInterface $clock,
        private LockoutPolicy $lockout = new LockoutPolicy(),
        private ?Sessions $sessions = null,
        private AccountIdGenerator $ids = new UlidAccountIdGenerator(),
        private AddressCanonicalizer $canonicalizer = new EmailCanonicalizer(),
        private ?AfterResponse $afterResponse = null,
        private ?SignInMethods $methods = null,
        private ?GrantRevocation $grants = null,
    ) {
    }

    /**
     * A new account, null when the address already has one.
     *
     * @throws Refused when the address is out of shape or the password breaks a rule
     */
    public function register(string $email, #[SensitiveParameter] ?string $password, ?string $displayName = null): ?Account
    {
        return $this->create($this->checked($email, $password, $displayName), $password, $displayName);
    }

    /**
     * Registration from a form: the address, the password and the name are checked now, so that a refusal answers at
     * once; with `AfterResponse`, the lookup, the hash, the new row and what follows for a new account wait until the
     * response is out, so that the page answers a known address and a new one in the same time, neither hash nor
     * write telling them apart.
     *
     * @param Closure(Account): void $registered what follows for a new account, such as its verification email
     *
     * @throws Refused when the address or the name is out of shape, or the password breaks a rule
     */
    public function registerAfterResponse(string $email, #[SensitiveParameter] ?string $password, ?string $displayName, Closure $registered): void
    {
        $normalized = $this->checked($email, $password, $displayName);
        $create = function () use ($normalized, $password, $displayName, $registered): void {
            $account = $this->create($normalized, $password, $displayName);

            if ($account instanceof Account) {
                $registered($account);
            }
        };

        if ($this->afterResponse instanceof AfterResponse) {
            $this->afterResponse->defer($create);
        } else {
            $create();
        }
    }

    public function get(string $id): ?Account
    {
        return $this->accounts->get($id);
    }

    public function findByEmail(string $email): ?Account
    {
        return $this->accounts->findByEmail($email);
    }

    public function verifyEmail(Account $account): void
    {
        if ($account->isEmailVerified()) {
            return;
        }

        $account->verifyEmail($this->clock->now());
        $this->accounts->save($account);
        $this->journal->record(IdentityEventType::EmailVerified, $account->id());
    }

    /**
     * Asks to sign in with another address: it waits, and the account keeps its address until `confirmEmailChange()`.
     * Asking for the current address drops the change that waited.
     *
     * @return bool whether a change now waits for its link
     *
     * @throws Refused when the address is out of shape or another account has it
     */
    public function changeEmail(Account $account, string $email): bool
    {
        try {
            $normalized = Account::normalizeEmail($email);
        } catch (InvalidValue) {
            throw Refused::because('email.invalid');
        }

        if ($normalized === $account->email()) {
            if (null !== $account->pendingEmail()) {
                $account->cancelEmailChange();
                $this->accounts->save($account);
            }

            return false;
        }

        $this->assertFree($account, $normalized);
        $account->requestEmailChange($normalized);
        $this->accounts->save($account);
        $this->journal->record(IdentityEventType::EmailChangeRequested, $account->id());

        return true;
    }

    /**
     * Makes the address that waited the sign-in address, verified, once: only while the stored account still waits for
     * the address the link was signed over — the one of the account given.
     *
     * @return ?string the former address, null when another use of the link, or another change, came first
     *
     * @throws Refused when another account took the address meanwhile
     */
    public function confirmEmailChange(Account $account): ?string
    {
        $pending = $account->pendingEmail();

        if (null === $pending) {
            return null;
        }

        $this->assertFree($account, $pending);
        $canonical = $this->canonicalizer->canonical($pending);
        $now = $this->clock->now();
        $previous = null;
        $this->accounts->apply($account, static function (Account $stored) use ($pending, $canonical, $now, &$previous): bool {
            if ($stored->pendingEmail() !== $pending) {
                return false;
            }

            $previous = $stored->confirmEmailChange($now, $canonical);

            return true;
        });

        if (null === $previous) {
            return null;
        }

        // The store may hand back the object given, changed already.
        if (null !== $account->pendingEmail()) {
            $account->confirmEmailChange($now, $canonical);
        }

        $this->journal->record(IdentityEventType::EmailChanged, $account->id());

        return $previous;
    }

    /**
     * Journals `AccountRenamed`, without the name, when it is another one.
     *
     * @throws Refused when the name is longer than 100 characters, or holds a control character or a line break
     */
    public function rename(Account $account, ?string $displayName): void
    {
        $former = $account->displayName();

        try {
            $account->rename($displayName);
        } catch (InvalidValue) {
            throw $this->nameRefused($displayName);
        }

        $this->accounts->save($account);

        if ($account->displayName() !== $former) {
            $this->journal->record(IdentityEventType::AccountRenamed, $account->id());
        }
    }

    /**
     * Sets a new password; the current one is checked when the account has one and it is given. Every session of the
     * account is closed but the one kept, the one the change is made in.
     *
     * @throws Refused when the current password does not match or the new one breaks a rule
     */
    public function changePassword(Account $account, #[SensitiveParameter] string $new, #[SensitiveParameter] ?string $current = null, ?string $keepSession = null): void
    {
        if (null !== $current && $account->hasPassword() && !$this->hasher->isPasswordValid(new AccountUser($account), $current)) {
            throw Refused::because('password.current_invalid');
        }

        if ([] !== $problems = $this->rules->problems($new, $account)) {
            throw Refused::because(...$problems);
        }

        $account->changePassword($this->hasher->hashPassword(new AccountUser($account), $new), $this->clock->now());
        $this->accounts->save($account);
        $this->journal->record(IdentityEventType::PasswordChanged, $account->id());
        $this->sessions?->closeAll($account, $keepSession);
    }

    /**
     * Sets the password a reset link asked for, and verifies the address the link reached, once: only while the stored
     * account still has the address and the password the link was signed over — those of the account given. Every
     * session of the account is closed. When the address was not verified yet, every other way to sign in is removed in
     * the same transaction.
     *
     * @return bool false when another use of the link, or another change of the password, came first
     *
     * @throws Refused when the new password breaks a rule
     */
    public function resetPassword(Account $account, #[SensitiveParameter] string $new): bool
    {
        if ([] !== $problems = $this->rules->problems($new, $account)) {
            throw Refused::because(...$problems);
        }

        $signedEmail = $account->email();
        $signedHash = $account->passwordHash();
        $signedAt = $account->passwordChangedAt()?->format('U.u');
        $hash = $this->hasher->hashPassword(new AccountUser($account), $new);
        $now = $this->clock->now();
        $methods = $this->methods;
        $verifies = false;
        $removed = [];
        $applied = $this->accounts->apply($account, static function (Account $stored) use ($signedEmail, $signedHash, $signedAt, $hash, $now, $methods, &$verifies, &$removed): bool {
            if ($stored->email() !== $signedEmail || $stored->passwordHash() !== $signedHash || $stored->passwordChangedAt()?->format('U.u') !== $signedAt) {
                return false;
            }

            $stored->changePassword($hash, $now);

            if (!$stored->isEmailVerified()) {
                $verifies = true;
                $removed = $methods?->removeAll($stored->id()) ?? [];

                if (null !== $stored->phone()) {
                    $stored->removePhone();
                    $removed['phone'] = 1;
                }

                $stored->verifyEmail($now);
            }

            return true;
        });

        if (!$applied) {
            return false;
        }

        $this->journal->record(IdentityEventType::PasswordChanged, $account->id(), ['reset' => true]);

        if ($verifies) {
            $this->journal->record(IdentityEventType::EmailVerified, $account->id());
        }

        if ([] !== $removed) {
            $this->journal->record(IdentityEventType::UnprovenMethodsRemoved, $account->id(), $removed);
        }

        $this->sessions?->closeAll($account);
        // Those issued in no session as well, which closing the sessions leaves.
        $this->grants?->revokeAll($account->id(), $now);

        return true;
    }

    public function removePassword(Account $account): void
    {
        $account->changePassword(null, $this->clock->now());
        $this->accounts->save($account);
        $this->journal->record(IdentityEventType::PasswordChanged, $account->id(), ['removed' => true]);
    }

    /**
     * Counts a failed sign-in with the password, and locks the account past the threshold.
     */
    public function recordFailedSignIn(Account $account): void
    {
        $now = $this->clock->now();
        $counted = null;
        $lockout = $this->lockout;
        $this->accounts->apply($account, static function (Account $stored) use ($now, $lockout, &$counted): bool {
            $wasLocked = $stored->isLocked($now);
            $stored->recordFailedSignIn($now, $lockout);
            $counted = [$stored->failedSignIns(), !$wasLocked && $stored->isLocked($now) ? $stored->lockedUntil() : null];

            return true;
        });

        if (null === $counted) {
            return;
        }

        [$failures, $lockedUntil] = $counted;
        $this->journal->record(IdentityEventType::SignInFailed, $account->id(), ['failures' => $failures]);

        if ($lockedUntil instanceof DateTimeImmutable) {
            $this->journal->record(IdentityEventType::AccountLocked, $account->id(), ['until' => $lockedUntil->getTimestamp()]);
        }
    }

    public function recordSignIn(Account $account): void
    {
        if (0 === $account->failedSignIns() && !$account->lockedUntil() instanceof DateTimeImmutable) {
            return;
        }

        $account->recordSignIn();
        $this->accounts->save($account);
    }

    /**
     * Moves an account to a state; leaving `active` closes every session of the account and the tokens issued in them.
     *
     * @return bool whether the state changed
     */
    public function changeState(Account $account, AccountState $state): bool
    {
        $from = $account->state();

        if (!$account->changeState($state, $this->clock->now())) {
            return false;
        }

        $this->accounts->save($account);
        $this->journal->record(IdentityEventType::AccountStateChanged, $account->id(), ['from' => $from->value, 'to' => $state->value]);

        if (!$state->signsIn()) {
            $this->sessions?->closeAll($account);
        }

        return true;
    }

    public function save(Account $account): void
    {
        $this->accounts->save($account);
    }

    private function nameRefused(?string $displayName): Refused
    {
        return Refused::because(mb_strlen(trim((string) $displayName)) > Account::NAME_MAX_LENGTH ? 'name.too_long' : 'name.invalid');
    }

    /**
     * The address of a registration in its normalized form, once the address, the password and the name are in shape.
     *
     * @throws Refused
     */
    private function checked(string $email, #[SensitiveParameter] ?string $password, ?string $displayName): string
    {
        try {
            $normalized = Account::normalizeEmail($email);
        } catch (InvalidValue) {
            throw Refused::because('email.invalid');
        }

        if (null !== $password && [] !== $problems = $this->rules->problems($password, email: $normalized)) {
            throw Refused::because(...$problems);
        }

        try {
            Account::normalizeName($displayName);
        } catch (InvalidValue) {
            throw $this->nameRefused($displayName);
        }

        return $normalized;
    }

    /**
     * The new account of a checked registration, null when the address already has one.
     */
    private function create(string $normalized, #[SensitiveParameter] ?string $password, ?string $displayName): ?Account
    {
        $canonical = $this->canonicalizer->canonical($normalized);
        $known = $this->accounts->findByEmail($normalized) ?? $this->accounts->findByCanonicalEmail($canonical);

        if ($known instanceof Account) {
            if (null !== $password) {
                // Hashed and thrown away, so that a known address takes as long to answer as a new account.
                $this->hasher->hashPassword(new AccountUser($known), $password);
            }

            $this->recordAfterResponse(IdentityEventType::RegistrationForKnownEmail, $known->id());

            return null;
        }

        $now = $this->clock->now();
        $account = Account::register($this->ids->generate(), $normalized, $now, $displayName, $canonical);

        if (null !== $password) {
            $account->changePassword($this->hasher->hashPassword(new AccountUser($account), $password), $now);
        }

        $this->accounts->save($account);
        $this->recordAfterResponse(IdentityEventType::AccountRegistered, $account->id());

        return $account;
    }

    private function recordAfterResponse(IdentityEventType $type, string $accountId): void
    {
        $record = fn () => $this->journal->record($type, $accountId);

        if ($this->afterResponse instanceof AfterResponse) {
            $this->afterResponse->defer($record);
        } else {
            $record();
        }
    }

    /**
     * @throws Refused when another account has the address, or another spelling of it
     */
    private function assertFree(Account $account, string $normalized): void
    {
        $holder = $this->accounts->findByEmail($normalized) ?? $this->accounts->findByCanonicalEmail($this->canonicalizer->canonical($normalized));

        if ($holder instanceof Account && $holder->id() !== $account->id()) {
            throw Refused::because('email.taken');
        }
    }
}
