<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\ShareLinks\Contract\DailySalts;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\Contract\MarksShareLinks;
use Phil\ShareLinks\Contract\RenewsPasswordHash;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\Contract\ThresholdListener;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\Exception\SharingRefused;
use SensitiveParameter;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Creates named links to a resource, opens them for their visitors, counts the visits and revokes the links.
 *
 * A link expires unless its owner says otherwise: a forgotten link stops working by itself. Visits are counted without
 * keeping an address, as a fingerprint under a salt that changes every day. The library reads no clock; the
 * application gives the moment.
 */
final readonly class ShareLinks
{
    private PasswordHasherInterface $passwords;

    /**
     * @param DateInterval      $defaultLifetime how long a link lasts when its owner gives no expiry; 30 days by default
     * @param array{cost?: int} $passwordOptions the cost of bcrypt, for instance a lower one in tests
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
        array $passwordOptions = [],
    ) {
        $this->passwords = new NativePasswordHasher(cost: $passwordOptions['cost'] ?? null);
    }

    /**
     * Creates a link and gives its token, once.
     *
     * @param ?DateTimeImmutable $expiresAt    when the link stops opening; null gives the default lifetime
     * @param bool               $neverExpires a link without expiry, asked for explicitly
     * @param ?string            $password     a password the visitor types, of 4096 bytes at most, kept only as its hash
     *
     * @throws InvalidShareLink when the id is taken, the password is empty or too long, an expiry is given with
     *                          $neverExpires, or the link breaks a rule of its form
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

        if (null !== $password && \strlen($password) > PasswordHasherInterface::MAX_PASSWORD_LENGTH) {
            throw InvalidShareLink::because(\sprintf('a password holds at most %d bytes', PasswordHasherInterface::MAX_PASSWORD_LENGTH));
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
            null === $password ? null : $this->passwords->hash($password),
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

            if ($link->revokedAt instanceof DateTimeImmutable) {
                return Opening::refused(Refusal::Revoked, $link);
            }
        }

        return Opening::granted(null === $password ? $link : $this->renewPasswordHash($link, $password));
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
            throw $this->unknown($id);
        }

        if ($link->revokedAt instanceof DateTimeImmutable) {
            return $link;
        }

        $revoked = $link->revoked($revokedBy, $now);

        if (!$this->links instanceof MarksShareLinks) {
            $this->links->save($revoked);

            return $revoked;
        }

        return $this->links->markRevoked($id, $revokedBy, $now) ? $revoked : $this->links->get($id) ?? throw $this->unknown($id);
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

    private function refusal(ShareLink $link, SharedResource $requested, DateTimeImmutable $now, #[SensitiveParameter] ?string $password): ?Refusal
    {
        $status = $link->status($now);
        if (ShareLinkStatus::Active !== $status) {
            return ShareLinkStatus::Revoked === $status ? Refusal::Revoked : Refusal::Expired;
        }

        if (null !== $link->passwordHash) {
            if (null === $password) {
                return Refusal::PasswordRequired;
            }

            if (!$this->passwords->verify($link->passwordHash, $password)) {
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

    private function renewPasswordHash(ShareLink $link, #[SensitiveParameter] string $password): ShareLink
    {
        if (!$this->links instanceof RenewsPasswordHash || null === $link->passwordHash || !$this->passwords->needsRehash($link->passwordHash)) {
            return $link;
        }

        $renewed = $this->passwords->hash($password);

        return $this->links->renewPasswordHash($link->id, $link->passwordHash, $renewed) ? $link->withPasswordHash($renewed) : $link;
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

        $alerted = $this->alert($link, $now);

        if (!$alerted instanceof ShareLink) {
            return $this->links->get($link->id) ?? $link;
        }

        $this->listener?->thresholdReached($alerted, $count);

        return $alerted;
    }

    /**
     * The link with its alert recorded; null when another opening recorded it, or the link was revoked, since it was read.
     */
    private function alert(ShareLink $link, DateTimeImmutable $now): ?ShareLink
    {
        if ($this->links instanceof MarksShareLinks) {
            return $this->links->markAlerted($link->id, $now) ? $link->alerted($now) : null;
        }

        // Read again just before it is saved whole, which narrows the race without closing it.
        $link = $this->links->get($link->id);
        if (!$link instanceof ShareLink || $link->alertedAt instanceof DateTimeImmutable || $link->revokedAt instanceof DateTimeImmutable) {
            return null;
        }

        $alerted = $link->alerted($now);
        $this->links->save($alerted);

        return $alerted;
    }

    private function unknown(string $id): SharingRefused
    {
        return SharingRefused::because(\sprintf('no link has the id "%s"', $id));
    }
}
