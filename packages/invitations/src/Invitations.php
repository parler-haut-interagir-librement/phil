<?php

declare(strict_types=1);

namespace Phil\Invitations;

use DateTimeImmutable;
use Phil\AccessLinks\Exception\InvalidToken;
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\LinkToken;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Contract\InvitationStoreInterface;
use Phil\Invitations\Exception\AcceptanceRefused;
use Phil\Invitations\Exception\AlreadyInvited;
use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\Exception\QuotaExceeded;
use Phil\Invitations\Exception\UnknownInvitation;
use Psr\Clock\ClockInterface;
use Random\Engine\Secure;
use Random\Randomizer;
use SensitiveParameter;

/**
 * Members invite new people, within limits: a personal invitation to one email address, or a shared link with a
 * number of uses; the person opens it, then accepts or declines it; the inviter resends or revokes it.
 *
 * The link carries an opaque token of phil/access-links, whose keyed hash alone is kept; a personal invitation keeps
 * the keyed hash of its address, and is accepted only by a person whose verified address hashes the same. The library
 * sends nothing and applies nothing: the application mails the link it is given and applies the grant it is handed.
 * It holds no state between calls and runs in a worker.
 */
final readonly class Invitations
{
    public const int MAX_LIST = 100;

    public const int MAX_ACCEPTANCES = 1_000;

    private const int ADDRESS_LOOKUP = 20;

    private AddressHasher $addresses;

    private Randomizer $randomizer;

    public function __construct(
        private InvitationStoreInterface $store,
        private TokenHasher $hasher,
        private LinkFormat $format,
        private ClockInterface $clock,
        private InvitationPolicy $policy = new InvitationPolicy(),
        ?Randomizer $randomizer = null,
    ) {
        $this->addresses = new AddressHasher($hasher);
        $this->randomizer = $randomizer ?? new Randomizer(new Secure());
    }

    /**
     * Invites one email address to a scope. The address is not kept, only its keyed hash: mail it the link returned.
     *
     * @param ?string $validity an ISO 8601 duration, the policy's when null, ninety days at the most
     *
     * @throws AlreadyInvited when the address holds a pending or an accepted invitation to the scope
     * @throws QuotaExceeded  when the inviter reached a limit of the policy
     */
    public function invite(string $scope, string $inviter, #[SensitiveParameter] string $address, Grant $grant = new Grant(), ?string $validity = null): IssuedInvitation
    {
        $now = $this->clock->now();
        $email = EmailAddress::of($address);
        Identifier::scope($scope);
        $expiresAt = $this->policy->expiry($now, $validity);
        $this->checkQuota(Identifier::member($inviter));

        $this->checkAddress($scope, $email, $now);

        return $this->issue(new Invitation(
            $this->newId(),
            InvitationKind::Personal,
            $scope,
            $inviter,
            $grant,
            $now,
            $expiresAt,
            $this->addresses->hash($email),
        ));
    }

    /**
     * Creates a shared link to a scope, accepted by up to `$maxUses` people, from the given domains only when some are
     * given.
     *
     * @param ?int         $maxUses        the policy's default when null
     * @param list<string> $allowedDomains the domains of the verified addresses that may accept; every domain when empty
     *
     * @throws QuotaExceeded when the inviter reached a limit of the policy
     */
    public function share(string $scope, string $inviter, Grant $grant = new Grant(), ?int $maxUses = null, array $allowedDomains = [], ?string $validity = null): IssuedInvitation
    {
        $now = $this->clock->now();
        $expiresAt = $this->policy->expiry($now, $validity);
        $invitation = new Invitation(
            $this->newId(),
            InvitationKind::Shared,
            $scope,
            $inviter,
            $grant,
            $now,
            $expiresAt,
            maxUses: $maxUses ?? $this->policy->defaultSharedUses,
            allowedDomains: $allowedDomains,
        );
        $this->checkQuota($inviter);

        return $this->issue($invitation);
    }

    /**
     * The invitation of a link and its status, or null when the link is malformed or unknown. Opening changes nothing:
     * the preview of a mail client spends no use.
     */
    public function open(#[SensitiveParameter] string $token): ?OpenedInvitation
    {
        $links = $this->linkHashes($token);
        $invitation = null === $links ? null : $this->store->findByLink($links);

        return $invitation instanceof Invitation ? new OpenedInvitation($invitation, $invitation->statusAt($this->clock->now())) : null;
    }

    /**
     * Accepts the invitation of a link for this person, and hands back the grant to apply. Accepting twice is no error:
     * the second call says it is not new. The store accepts only while the link is still the invitation's own, so that
     * a link sent again in between, whose former one was leaked, decides nothing.
     *
     * @throws AcceptanceRefused with the reason the page may show
     */
    public function accept(#[SensitiveParameter] string $token, Acceptor $acceptor): AcceptedInvitation
    {
        $links = $this->linkHashes($token) ?? throw AcceptanceRefused::because(Refusal::Ended);
        $invitation = $this->store->findByLink($links) ?? throw AcceptanceRefused::because(Refusal::Ended);
        $this->checkAcceptor($invitation, $acceptor);
        $now = $this->clock->now();
        $outcome = $this->store->accept($invitation->id, $links, $acceptor->member, $now);

        if (AcceptOutcome::Unavailable === $outcome) {
            throw AcceptanceRefused::because(InvitationStatus::Full === $invitation->statusAt($now) ? Refusal::Full : Refusal::Ended);
        }

        $acceptance = $this->store->acceptanceOf($invitation->id, $acceptor->member) ?? new Acceptance($invitation->id, $acceptor->member, $now);

        return new AcceptedInvitation($this->invitation($invitation->id), $acceptance, AcceptOutcome::Accepted === $outcome);
    }

    /**
     * Declines the personal invitation of a link: it no longer opens for acceptance, and the inviter may see why. As for
     * an acceptance, a link sent again in between declines nothing.
     *
     * @throws AcceptanceRefused when the link is not that of a pending personal invitation
     */
    public function decline(#[SensitiveParameter] string $token): Invitation
    {
        $links = $this->linkHashes($token) ?? throw AcceptanceRefused::because(Refusal::Ended);
        $invitation = $this->store->findByLink($links);

        if (!$invitation instanceof Invitation || !$this->store->decline($invitation->id, $links, $this->clock->now())) {
            throw AcceptanceRefused::because(Refusal::Ended);
        }

        return $this->invitation($invitation->id);
    }

    /**
     * Sends an invitation again with a fresh link and a fresh validity, expired or not: the former link no longer opens.
     * A personal invitation is sent again only to its own address, which the caller gives again since the store does
     * not keep it, and only while that address holds no other pending or accepted invitation to the scope. One that
     * expired counts again among the pending ones of its inviter.
     *
     * @throws UnknownInvitation
     * @throws AlreadyInvited    when the address holds another pending or accepted invitation to the scope
     * @throws QuotaExceeded     when the invitation was sent again as often as the policy allows, used up, revoked or
     *                           declined, or when it expired and the inviter has as many pending ones as the policy allows
     */
    public function resend(string $invitationId, #[SensitiveParameter] ?string $address = null, ?string $validity = null): IssuedInvitation
    {
        $invitation = $this->invitation($invitationId);
        $now = $this->clock->now();
        $expiresAt = $this->policy->expiry($now, $validity);

        if (InvitationKind::Personal === $invitation->kind) {
            $email = null === $address ? null : EmailAddress::of($address);

            if (!$email instanceof EmailAddress || !$this->addresses->matches((string) $invitation->addressHash, $email)) {
                throw InvalidInvitation::because('A personal invitation is sent again to the address it was sent to.');
            }

            $this->checkAddress($invitation->scope, $email, $now, $invitation->id);
        }

        if (InvitationStatus::Expired === $invitation->statusAt($now)) {
            $this->checkPending($invitation->inviter, $now);
        }

        $token = LinkToken::generate($this->randomizer);

        if (!$this->store->replaceLink($invitationId, $this->hasher->hash($token), $expiresAt, $this->policy->maxResends)) {
            throw QuotaExceeded::resends($this->policy->maxResends);
        }

        return new IssuedInvitation($this->invitation($invitationId), $token, $this->format->for($token));
    }

    /**
     * Revokes an invitation: its link no longer opens for acceptance. False when it was revoked already.
     *
     * @throws UnknownInvitation
     */
    public function revoke(string $invitationId): bool
    {
        $this->invitation($invitationId);

        return $this->store->revoke($invitationId, $this->clock->now());
    }

    /**
     * @throws UnknownInvitation
     */
    public function invitation(string $invitationId): Invitation
    {
        return $this->store->get(Identifier::invitation($invitationId)) ?? throw UnknownInvitation::withId($invitationId);
    }

    /**
     * The invitations an inviter sent, newest first: what an "invitations sent" page lists.
     *
     * @return list<Invitation>
     */
    public function sentBy(string $inviter, int $limit = self::MAX_LIST): array
    {
        return $this->store->sentBy(Identifier::member($inviter), max(1, min($limit, self::MAX_LIST)));
    }

    /**
     * The people who joined through an invitation, in the order they did.
     *
     * @return list<Acceptance>
     */
    public function acceptances(string $invitationId, int $limit = self::MAX_ACCEPTANCES): array
    {
        return $this->store->acceptances(Identifier::invitation($invitationId), max(1, min($limit, self::MAX_ACCEPTANCES)));
    }

    /**
     * How many invitations the inviter may still send now, under both limits of the policy.
     */
    public function remainingFor(string $inviter): int
    {
        $now = $this->clock->now();
        $pending = $this->store->countPending(Identifier::member($inviter), $now);
        $created = $this->store->countCreatedSince($inviter, $now->sub($this->policy->window));

        return max(0, min($this->policy->maxPending - $pending, $this->policy->maxPerWindow - $created));
    }

    /**
     * Deletes the invitations that ended — revoked, declined or expired — longer ago than the retention, an ISO 8601
     * duration; returns how many.
     */
    public function purge(string $retention = 'P30D'): int
    {
        return $this->store->purge($this->clock->now()->sub(InvitationPolicy::duration($retention, 'retention')));
    }

    private function checkQuota(string $inviter): void
    {
        $now = $this->clock->now();
        $this->checkPending($inviter, $now);

        if ($this->store->countCreatedSince($inviter, $now->sub($this->policy->window)) >= $this->policy->maxPerWindow) {
            throw QuotaExceeded::window($this->policy->maxPerWindow, $this->policy->windowDuration);
        }
    }

    private function checkPending(string $inviter, DateTimeImmutable $now): void
    {
        if ($this->store->countPending($inviter, $now) >= $this->policy->maxPending) {
            throw QuotaExceeded::pending($this->policy->maxPending);
        }
    }

    /**
     * @param ?string $except the invitation being sent again, which is not another one
     */
    private function checkAddress(string $scope, EmailAddress $email, DateTimeImmutable $now, ?string $except = null): void
    {
        foreach ($this->store->findByAddress($scope, $this->addresses->candidates($email), self::ADDRESS_LOOKUP + (null === $except ? 0 : 1)) as $other) {
            if ($other->id === $except) {
                continue;
            }

            match ($other->statusAt($now)) {
                InvitationStatus::Pending => throw AlreadyInvited::pending($scope, $other->id),
                InvitationStatus::Accepted => throw AlreadyInvited::accepted($scope, $other->id),
                default => null,
            };
        }
    }

    private function checkAcceptor(Invitation $invitation, Acceptor $acceptor): void
    {
        if ($acceptor->member === $invitation->inviter) {
            throw AcceptanceRefused::because(Refusal::OwnInvitation);
        }

        $address = $acceptor->verifiedAddress;

        if (InvitationKind::Personal === $invitation->kind || [] !== $invitation->allowedDomains) {
            if (!$address instanceof EmailAddress) {
                throw AcceptanceRefused::because(Refusal::AddressRequired);
            }

            if (InvitationKind::Personal === $invitation->kind && !$this->addresses->matches((string) $invitation->addressHash, $address)) {
                throw AcceptanceRefused::because(Refusal::AddressMismatch);
            }

            if (!$invitation->allowsDomain($address->domain)) {
                throw AcceptanceRefused::because(Refusal::DomainNotAllowed);
            }
        }
    }

    private function issue(Invitation $invitation): IssuedInvitation
    {
        $token = LinkToken::generate($this->randomizer);
        $this->store->add($invitation, $this->hasher->hash($token));

        return new IssuedInvitation($invitation, $token, $this->format->for($token));
    }

    /**
     * The hashes of a link under each key of the hasher, or null when the link is malformed.
     *
     * @return ?non-empty-list<string>
     */
    private function linkHashes(#[SensitiveParameter] string $token): ?array
    {
        try {
            return $this->hasher->candidates(LinkToken::parse($token));
        } catch (InvalidToken) {
            return null;
        }
    }

    private function newId(): string
    {
        return $this->randomizer->getBytesFromString('0123456789abcdef', 32);
    }
}
