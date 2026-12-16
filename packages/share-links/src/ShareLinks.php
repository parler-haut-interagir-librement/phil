<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\ShareLinks\Contract\DailySalts;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\Contract\ThresholdListener;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\Exception\SharingRefused;
use SensitiveParameter;

/**
 * Creates named links to a resource, opens them for their visitors, counts the visits and revokes the links.
 *
 * A link expires unless its owner says otherwise: a forgotten link stops working by itself. Visits are counted without
 * keeping an address, as a fingerprint under a salt that changes every day. The library reads no clock; the
 * application gives the moment.
 */
final readonly class ShareLinks
{
    /**
     * @param DateInterval         $defaultLifetime how long a link lasts when its owner gives no expiry; 30 days by default
     * @param array<string, mixed> $passwordOptions the options of `password_hash()`, such as a lower bcrypt cost in tests
     */
    public function __construct(
        private ShareLinkStore $links,
        private VisitStore $visits,
        private DailySalts $salts,
        private TokenHasher $tokens,
        private Hierarchy $hierarchy = new NoHierarchy(),
        private SharingPolicy $policy = new SharingAllowed(),
        private ?ThresholdListener $listener = null,
        private DateInterval $defaultLifetime = new DateInterval('P30D'),
        private array $passwordOptions = [],
    ) {
    }

    /**
     * Creates a link and gives its token, once.
     *
     * @param ?DateTimeImmutable $expiresAt    when the link stops opening; null gives the default lifetime
     * @param bool               $neverExpires a link without expiry, asked for explicitly
     * @param ?string            $password     a password the visitor types, kept only as its hash
     *
     * @throws InvalidShareLink when the id is taken, the password is empty, an expiry is given with $neverExpires, or the
     *                          link breaks a rule of its form
     * @throws SharingRefused   when sharing is turned off for the resource or a container above it
     */
    public function create(
        string $id,
        string $label,
        SharedResource $resource,
        string $createdBy,
        DateTimeImmutable $now,
        ?DateTimeImmutable $expiresAt = null,
        bool $neverExpires = false,
        #[SensitiveParameter]
        ?string $password = null,
        bool $includeDescendants = false,
        ?int $alertThreshold = null,
    ): IssuedLink {
        if ($this->links->get($id) instanceof ShareLink) {
            throw InvalidShareLink::because(\sprintf('the id "%s" is taken', $id));
        }

        if ($neverExpires && $expiresAt instanceof DateTimeImmutable) {
            throw InvalidShareLink::because('a link that never expires has no expiry');
        }

        if ('' === $password) {
            throw InvalidShareLink::because('a password is not empty');
        }

        if (!$this->sharingAllowed([$resource, ...$this->hierarchy->ancestorsOf($resource)])) {
            throw SharingRefused::because('sharing is turned off for the resource or a container above it');
        }

        $token = TokenHasher::generate();
        $link = new ShareLink(
            $id,
            $label,
            $resource,
            $includeDescendants,
            $this->tokens->hash($token),
            $createdBy,
            $now,
            $neverExpires ? null : ($expiresAt ?? $now->add($this->defaultLifetime)),
            null === $password ? null : password_hash($password, \PASSWORD_DEFAULT, $this->passwordOptions),
            $alertThreshold,
        );
        $this->links->save($link);

        return new IssuedLink($link, $token);
    }

    /**
     * Opens the resource a visitor asks for with a token, and counts the visit when the link opens it.
     *
     * @param SharedResource $requested the resource itself, or one below it when the link covers its descendants
     * @param ?Visitor       $visitor   who opens the page; null when the request is not a visit, such as an image of
     *                                  the page
     */
    public function open(
        #[SensitiveParameter]
        string $token,
        SharedResource $requested,
        DateTimeImmutable $now,
        #[SensitiveParameter]
        ?string $password = null,
        ?Visitor $visitor = null,
    ): Opening {
        $link = TokenHasher::isWellFormed($token) ? $this->links->findByTokenHash($this->tokens->hash($token)) : null;
        if (!$link instanceof ShareLink) {
            return Opening::refused(Refusal::UnknownLink);
        }

        $refusal = $this->refusal($link, $requested, $now, $password);
        if ($refusal instanceof Refusal) {
            return Opening::refused($refusal, $link);
        }

        if ($visitor instanceof Visitor) {
            $link = $this->count($link, $visitor, $now);
        }

        return Opening::granted($link);
    }

    /**
     * Revokes a link; a link already revoked keeps its first revocation.
     *
     * @throws SharingRefused when no link has this id
     */
    public function revoke(string $id, string $revokedBy, DateTimeImmutable $now): ShareLink
    {
        $link = $this->links->get($id);
        if (!$link instanceof ShareLink) {
            throw SharingRefused::because(\sprintf('no link has the id "%s"', $id));
        }

        if ($link->revokedAt instanceof DateTimeImmutable) {
            return $link;
        }

        $revoked = $link->revoked($revokedBy, $now);
        $this->links->save($revoked);

        return $revoked;
    }

    /**
     * @return list<ShareLink> the links made for the resource, in any state, for the page that manages them
     */
    public function linksFor(SharedResource $resource): array
    {
        return $this->links->forResource($resource);
    }

    public function visits(string $id): VisitCount
    {
        return $this->visits->count($id);
    }

    private function refusal(ShareLink $link, SharedResource $requested, DateTimeImmutable $now, ?string $password): ?Refusal
    {
        $status = $link->status($now);
        if (ShareLinkStatus::Active !== $status) {
            return ShareLinkStatus::Revoked === $status ? Refusal::Revoked : Refusal::Expired;
        }

        if (null !== $link->passwordHash) {
            if (null === $password) {
                return Refusal::PasswordRequired;
            }

            if (!password_verify($password, $link->passwordHash)) {
                return Refusal::WrongPassword;
            }
        }

        $ancestors = $this->hierarchy->ancestorsOf($requested);
        if (!$this->sharingAllowed([$requested, ...$ancestors])) {
            return Refusal::SharingDisabled;
        }

        if ($link->resource->equals($requested)) {
            return null;
        }

        if ($link->includesDescendants) {
            foreach ($ancestors as $ancestor) {
                if ($link->resource->equals($ancestor)) {
                    return null;
                }
            }
        }

        return Refusal::OutsideScope;
    }

    /**
     * @param list<SharedResource> $chain
     */
    private function sharingAllowed(array $chain): bool
    {
        return array_all($chain, fn (SharedResource $resource): bool => $this->policy->allowsSharing($resource));
    }

    private function count(ShareLink $link, Visitor $visitor, DateTimeImmutable $now): ShareLink
    {
        $day = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        $fingerprint = hash_hmac('sha256', $link->id."\0".$visitor->ipAddress."\0".$visitor->userAgent, $this->salts->saltFor($day));
        $this->visits->record($link->id, $day, $fingerprint);

        if (null === $link->alertThreshold || $link->alertedAt instanceof DateTimeImmutable) {
            return $link;
        }

        $count = $this->visits->count($link->id);
        if ($count->total < $link->alertThreshold) {
            return $link;
        }

        $alerted = $link->alerted($now);
        $this->links->save($alerted);
        $this->listener?->thresholdReached($alerted, $count);

        return $alerted;
    }
}
