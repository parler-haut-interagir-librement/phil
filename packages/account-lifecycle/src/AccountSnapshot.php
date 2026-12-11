<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\InvalidAccount;

/**
 * What the lifecycle reads of an account, as the application's source gives it.
 *
 * `lastActivityAt` is activity in the broad sense: a sign-in, an API call, a purchase, the keep-alive link. A verified
 * contact is an address a notice can reach. `relationEndedAt` is the end of the account's last relation — a
 * subscription, a membership —, null when none ended; a relation still going on is an exemption rule of the
 * application. Tags name what exemption rules read: a service account, an administrator, a paying account.
 * `guardians` names the accounts of the adults who answer for a child's account — its parents, its tutor —, and
 * `wards` the children's accounts an adult answers for: `SharedGuardianActivity` reads both links, so the source fills
 * each side.
 */
final readonly class AccountSnapshot
{
    public const int MAX_TAGS = 32;

    public const int MAX_GUARDIANS = 8;

    public const int MAX_WARDS = 32;

    /** @var list<string> */
    public array $tags;

    /** @var list<string> */
    public array $guardians;

    /** @var list<string> */
    public array $wards;

    /**
     * @param list<string> $tags
     * @param list<string> $guardians
     * @param list<string> $wards
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $lastActivityAt,
        public bool $verifiedContact,
        public ?DateTimeImmutable $relationEndedAt = null,
        array $tags = [],
        array $guardians = [],
        array $wards = [],
    ) {
        AccountId::check($id);

        if (\count($tags) > self::MAX_TAGS) {
            throw InvalidAccount::because(\sprintf('an account carries %d tags at most; got %d', self::MAX_TAGS, \count($tags)));
        }

        $this->tags = array_values(array_unique($tags));

        if (\count($guardians) > self::MAX_GUARDIANS) {
            throw InvalidAccount::because(\sprintf('an account names %d guardians at most; got %d', self::MAX_GUARDIANS, \count($guardians)));
        }

        foreach ($guardians as $guardian) {
            if (AccountId::check($guardian) === $id) {
                throw InvalidAccount::because(\sprintf('account "%s" cannot be its own guardian', $id));
            }
        }

        $this->guardians = array_values(array_unique($guardians));

        if (\count($wards) > self::MAX_WARDS) {
            throw InvalidAccount::because(\sprintf('an account names %d wards at most; got %d', self::MAX_WARDS, \count($wards)));
        }

        foreach ($wards as $ward) {
            if (AccountId::check($ward) === $id) {
                throw InvalidAccount::because(\sprintf('account "%s" cannot be its own ward', $id));
            }
        }

        $this->wards = array_values(array_unique($wards));
    }

    /**
     * Where the inactivity counts from: the last activity, or the end of the last relation when it came later.
     */
    public function inactiveSince(): DateTimeImmutable
    {
        return $this->relationEndedAt instanceof DateTimeImmutable && $this->relationEndedAt > $this->lastActivityAt ? $this->relationEndedAt : $this->lastActivityAt;
    }

    public function hasTag(string $tag): bool
    {
        return \in_array($tag, $this->tags, true);
    }
}
