<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use Closure;
use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\Contract\AccountMailer;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Security\LockoutPolicy;
use Psr\Clock\ClockInterface;

/**
 * The codes tried at the second step of a sign-in, counted on the account: signing in again, or from another network
 * address, starts no new count. Past the threshold of the policy, no code is read until the wait is over, a right one
 * included; a passkey still signs in. Only a right code clears the count.
 *
 * Each code is counted under a lock of the account's row before it is checked, so that many sent at once are not all
 * checked against the count of the first.
 */
final readonly class CodeAttempts
{
    public function __construct(
        private AccountRepository $accounts,
        private Journal $journal,
        private ClockInterface $clock,
        private LockoutPolicy $policy = new LockoutPolicy(10),
        private ?AccountMailer $mailer = null,
    ) {
    }

    /**
     * @param Closure(): bool $check whether the code is right
     *
     * @throws Refused `code.locked` while the account waits
     */
    public function attempt(Account $account, Closure $check): bool
    {
        $now = $this->clock->now();
        $policy = $this->policy;
        $failures = null;
        $lockedUntil = null;
        $applied = $this->accounts->apply($account, static function (Account $stored) use ($now, $policy, &$failures, &$lockedUntil): bool {
            if ($stored->areCodesLocked($now)) {
                return false;
            }

            $stored->countCode($now, $policy);
            $failures = $stored->failedCodes();
            $lockedUntil = $stored->codesLockedUntil();

            return true;
        });

        if (!$applied) {
            throw Refused::because('code.locked');
        }

        if ($check()) {
            $this->accounts->apply($account, static function (Account $stored): bool {
                $stored->clearFailedCodes();

                return true;
            });

            return true;
        }

        $this->journal->record(IdentityEventType::CodeFailed, $account->id(), ['failures' => $failures]);

        if ($lockedUntil instanceof DateTimeImmutable) {
            $this->journal->record(IdentityEventType::CodesLocked, $account->id(), ['until' => $lockedUntil->getTimestamp()]);

            // The first lock only: whoever goes on guessing would otherwise fill the mailbox of the person.
            if ($failures === $policy->threshold) {
                $this->mailer?->sendCodesLocked($account);
            }
        }

        return false;
    }
}
