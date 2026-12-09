<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use DateInterval;
use DateTimeImmutable;
use Phil\VerificationMarks\Contract\VerificationMarksStoreInterface;
use Phil\VerificationMarks\Contract\VerifierPolicyInterface;
use Phil\VerificationMarks\Event\MarkIssued;
use Phil\VerificationMarks\Event\MarkRevoked;
use Phil\VerificationMarks\Exception\ChallengeNotFound;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Exception\MarkNotFound;
use Phil\VerificationMarks\Exception\NotAllowed;
use Phil\VerificationMarks\Exception\ProofNotFound;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The marks that tell readers what is known of an account — an author, a publisher, an organization — each with its
 * proof: a site that links back with `rel="me"`, a domain proven by DNS or by a file it serves, a statement confirmed by
 * a verifier the application trusts, a membership recognized by an organization, or the plain fact that the account is
 * automated. No mark is sold, and none says "verified" alone.
 *
 * Every mark shows who gave it and when. A mark is revoked, never deleted: the history of a subject keeps who revoked
 * it, when and why. The links and the domains are checked again over time, and a proof no longer found revokes its
 * mark.
 *
 * The service holds no state between calls: one instance serves every request of a worker. Fetching a page or
 * resolving a TXT record belongs to the application, through its own HTTP client and resolver.
 */
final readonly class VerificationMarks
{
    /** The most standing marks one subject holds. */
    public const int MAX_STANDING_MARKS = 50;

    /** How long a domain challenge waits for its proof. */
    public const string CHALLENGE_LIFETIME = 'P7D';

    /** The most marks or subjects one read gives. */
    public const int MAX_PAGE = 1000;

    public const string LINK_LOST = 'The rel="me" link back is no longer found.';

    public const string DOMAIN_LOST = 'The domain no longer holds its proof.';

    private VerifierPolicyInterface $policy;

    private string $proofName;

    private RelMeReader $reader;

    /**
     * @param string $proofName the name of the TXT record and of the file a domain proof uses; see DomainProof
     */
    public function __construct(
        private VerificationMarksStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?VerifierPolicyInterface $policy = null,
        string $proofName = DomainProof::DEFAULT_NAME,
    ) {
        $this->policy = $policy ?? new NamedVerifiers();
        $this->proofName = DomainProof::name($proofName);
        $this->reader = new RelMeReader();
    }

    /**
     * Marks the site as the subject's when its page links back to the profile with `rel="me"`. Confirming a site that
     * already stands refreshes its check.
     *
     * @param string $profileUrl the subject's profile on this application, as the site links to it
     * @param string $siteUrl    the site the subject names, which the page was fetched from
     * @param string $html       the page the application fetched at the site address
     *
     * @throws InvalidMark      when an address is not an absolute http or https address
     * @throws ProofNotFound    when the page holds no link back
     * @throws MarkLimitReached when the subject holds `MAX_STANDING_MARKS` standing marks already
     */
    public function confirmLink(SubjectRef $subject, string $profileUrl, string $siteUrl, string $html): Mark
    {
        $profile = WebAddress::of($profileUrl, 'The profile address');
        $site = WebAddress::of($siteUrl, 'The site address');

        if (!$this->reader->linksBack($html, $site, $profile)) {
            throw ProofNotFound::linkBack();
        }

        return $this->issue($subject, Kind::Link, $site, null, $profile);
    }

    /**
     * Starts the proof of a domain: the subject publishes the challenge's value in a TXT record or a file before it
     * expires, then asks for confirmDomain(). A new start replaces the pending challenge of the same domain.
     */
    public function startDomainProof(SubjectRef $subject, string $domain): DomainChallenge
    {
        $now = $this->clock->now();
        $challenge = new DomainChallenge($subject, new DomainProof($this->proofName, DomainName::of($domain), sodium_bin2hex(random_bytes(16))), $now, $now->add(new DateInterval(self::CHALLENGE_LIFETIME)));
        $this->store->saveChallenge($challenge);

        return $challenge;
    }

    /**
     * Marks the domain as the subject's when a TXT record or the file holds the pending challenge's value.
     *
     * @param list<string> $txtRecords the TXT records of the challenge's record name
     * @param string|null  $body       the file served at the challenge's well-known address
     *
     * @throws InvalidMark       when the domain is not a domain name
     * @throws ChallengeNotFound when no challenge is pending, or it expired
     * @throws ProofNotFound     when neither holds the value
     * @throws MarkLimitReached  when the subject holds `MAX_STANDING_MARKS` standing marks already
     */
    public function confirmDomain(SubjectRef $subject, string $domain, array $txtRecords = [], ?string $body = null): Mark
    {
        $domain = DomainName::of($domain);
        $challenge = $this->store->findChallenge($subject, $domain);

        if (!$challenge instanceof DomainChallenge || $challenge->isExpiredAt($this->clock->now())) {
            throw ChallengeNotFound::for($domain);
        }

        if (!$challenge->proof->isFoundIn($txtRecords, $body)) {
            throw ProofNotFound::domain();
        }

        $mark = $this->issue($subject, Kind::Domain, $domain, null, $challenge->proof->token);
        $this->store->deleteChallenge($subject, $domain);

        return $mark;
    }

    /**
     * Grants the subject a mark that says what the verifier checked, under the verifier's name: "author of the book",
     * "press officer of the city". Granting the same statement again gives the standing mark.
     *
     * @throws InvalidMark      when the verifier or the statement is out of its bounds
     * @throws NotAllowed       when the policy does not trust the verifier
     * @throws MarkLimitReached when the subject holds `MAX_STANDING_MARKS` standing marks already
     */
    public function grant(string $verifier, SubjectRef $subject, string $statement): Mark
    {
        $verifier = Identifier::member($verifier);
        $statement = Text::statement($statement);

        if (!$this->policy->mayGrant($verifier, $subject)) {
            throw NotAllowed::for($verifier);
        }

        return $this->issue($subject, Kind::Granted, $statement, $verifier);
    }

    /**
     * Recognizes the subject as a member of the organization, through a member who speaks for it.
     *
     * @throws InvalidMark      when the spokesperson is not an identifier
     * @throws NotAllowed       when the policy does not let the member speak for the organization
     * @throws MarkLimitReached when the subject holds `MAX_STANDING_MARKS` standing marks already
     */
    public function recognizeMember(string $spokesperson, SubjectRef $subject, SubjectRef $organization): Mark
    {
        $spokesperson = Identifier::member($spokesperson);

        if (!$this->policy->mayRecognize($spokesperson, $organization)) {
            throw NotAllowed::for($spokesperson);
        }

        return $this->issue($subject, Kind::Membership, $organization->key(), $spokesperson);
    }

    /**
     * Marks the account as automated. Without a member, the application declares it on its own authority, such as the
     * account's owner ticking "this account is a robot"; with one, the policy must let that member grant marks.
     *
     * @throws InvalidMark      when the member is not an identifier
     * @throws NotAllowed       when the policy does not trust the member
     * @throws MarkLimitReached when the subject holds `MAX_STANDING_MARKS` standing marks already
     */
    public function declareAutomated(SubjectRef $subject, ?string $by = null): Mark
    {
        if (null !== $by) {
            $by = Identifier::member($by);

            if (!$this->policy->mayGrant($by, $subject)) {
                throw NotAllowed::for($by);
            }
        }

        return $this->issue($subject, Kind::Automated, '', $by);
    }

    /**
     * Revokes a standing mark, keeping it with who revoked it, when and why. Without a member, the application revokes it
     * on its own authority, such as the subject taking its own mark off; with one, that member must be its issuer, a
     * member the policy trusts to grant to the subject, or, for a membership, one who speaks for the organization.
     *
     * @throws InvalidMark  when the reason or the member is out of its bounds
     * @throws MarkNotFound when no standing mark has that identifier
     * @throws NotAllowed   when the member may not revoke it
     */
    public function revoke(string $mark, string $reason, ?string $by = null): Mark
    {
        $found = $this->standing($mark, null);
        $reason = Text::line($reason, 'A reason');

        if (null !== $by) {
            $by = Identifier::member($by);

            if (!$this->mayRevoke($by, $found)) {
                throw NotAllowed::for($by);
            }
        }

        return $this->revokeMark($found, $by, $reason);
    }

    /**
     * Checks a site's link back again: found, the mark's check is refreshed; lost, the mark is revoked by the library.
     *
     * @param string $html the page the application fetched again at the mark's claim, its site address
     *
     * @throws MarkNotFound when no standing link mark has that identifier
     */
    public function recheckLink(string $mark, string $html): Mark
    {
        $found = $this->standing($mark, Kind::Link);

        if ($this->reader->linksBack($html, $found->claim, (string) $found->proof)) {
            return $this->checked($found);
        }

        return $this->revokeMark($found, null, self::LINK_LOST);
    }

    /**
     * Checks a domain again for the token it was proven with: found, the mark's check is refreshed; lost, the mark is
     * revoked by the library.
     *
     * @param list<string> $txtRecords the TXT records of the proof's record name
     * @param string|null  $body       the file served at the proof's well-known address
     *
     * @throws MarkNotFound when no standing domain mark has that identifier
     */
    public function recheckDomain(string $mark, array $txtRecords = [], ?string $body = null): Mark
    {
        $found = $this->standing($mark, Kind::Domain);

        if ($this->proofOf($found)->isFoundIn($txtRecords, $body)) {
            return $this->checked($found);
        }

        return $this->revokeMark($found, null, self::DOMAIN_LOST);
    }

    /**
     * What the TXT record or the file of a standing domain mark must still hold, for its recheck.
     *
     * @throws MarkNotFound when no standing domain mark has that identifier
     */
    public function domainProofOf(string $mark): DomainProof
    {
        return $this->proofOf($this->standing($mark, Kind::Domain));
    }

    /**
     * The standing links and domains last checked before that time, the oldest check first: those to check again.
     *
     * @return list<Mark>
     *
     * @throws InvalidMark when the limit is not 1 to `MAX_PAGE`
     */
    public function dueForRecheck(DateTimeImmutable $checkedBefore, int $limit = 100): array
    {
        return $this->store->provenCheckedBefore($checkedBefore, $this->page($limit));
    }

    /**
     * Any mark, standing or revoked.
     *
     * @throws InvalidMark  when the identifier is not a ULID
     * @throws MarkNotFound when no mark has that identifier
     */
    public function mark(string $mark): Mark
    {
        return $this->store->find(Identifier::mark($mark)) ?? throw MarkNotFound::for($mark);
    }

    /**
     * The standing marks of the subject, in the order they were issued: what a page shows beside its name.
     *
     * @return list<Mark>
     */
    public function marksOf(SubjectRef $subject): array
    {
        return array_values(array_filter($this->store->marksOf($subject), static fn (Mark $mark): bool => $mark->isStanding()));
    }

    /**
     * Every mark the subject ever held, revoked ones included, in the order they were issued.
     *
     * @return list<Mark>
     */
    public function historyOf(SubjectRef $subject): array
    {
        return $this->store->marksOf($subject);
    }

    public function has(SubjectRef $subject, Kind $kind): bool
    {
        return array_any($this->marksOf($subject), static fn (Mark $mark): bool => $kind === $mark->kind);
    }

    /**
     * Whether the account is marked automated, to show it beside its name or to leave it out of a list.
     */
    public function isAutomated(SubjectRef $subject): bool
    {
        return $this->has($subject, Kind::Automated);
    }

    /**
     * The subjects holding a standing mark of that kind, such as every automated account, to filter a list by.
     *
     * @return list<SubjectRef>
     *
     * @throws InvalidMark when the limit is not 1 to `MAX_PAGE`, or the offset is negative
     */
    public function subjectsWith(Kind $kind, int $limit = 100, int $offset = 0): array
    {
        if ($offset < 0) {
            throw InvalidMark::because('An offset is 0 or more.');
        }

        return $this->store->subjectsWith($kind, $this->page($limit), $offset);
    }

    /**
     * The marks the member issued or revoked, for the export of the member's data.
     *
     * @return list<Mark>
     *
     * @throws InvalidMark when the member is not an identifier
     */
    public function exportOf(string $member): array
    {
        return $this->store->marksInvolving(Identifier::member($member));
    }

    /**
     * Removes every mark and every pending challenge of a subject that is deleted.
     */
    public function forgetSubject(SubjectRef $subject): void
    {
        $this->store->forgetSubject($subject);
    }

    /**
     * Takes a deleted member's name off the marks it issued or revoked; the marks stay, their issuer or revoker null.
     */
    public function forgetMember(string $member): void
    {
        $this->store->forgetMember(Identifier::member($member));
    }

    private function issue(SubjectRef $subject, Kind $kind, string $claim, ?string $issuer, ?string $proof = null): Mark
    {
        $existing = $this->store->findStanding($subject, $kind, $claim);

        if ($existing instanceof Mark) {
            return $kind->isProven() ? $this->checked($existing, $proof) : $existing;
        }

        if ($this->store->countStanding($subject) >= self::MAX_STANDING_MARKS) {
            throw MarkLimitReached::for($subject->key(), self::MAX_STANDING_MARKS);
        }

        $now = $this->clock->now();
        $mark = new Mark(new Ulid()->toBase32(), $subject, $kind, $claim, $issuer, $now, $now, $proof);
        $this->store->save($mark);
        $this->events?->dispatch(new MarkIssued($mark->id, $subject->key(), $kind->value));

        return $mark;
    }

    private function checked(Mark $mark, ?string $proof = null): Mark
    {
        $checked = $mark->checked($this->clock->now(), $proof ?? $mark->proof);
        $this->store->save($checked);

        return $checked;
    }

    private function revokeMark(Mark $mark, ?string $by, string $reason): Mark
    {
        $revoked = $mark->revoked($this->clock->now(), $by, $reason);
        $this->store->save($revoked);
        $this->events?->dispatch(new MarkRevoked($mark->id, $mark->subject->key(), $mark->kind->value));

        return $revoked;
    }

    private function standing(string $mark, ?Kind $kind): Mark
    {
        $found = $this->store->find(Identifier::mark($mark));

        if (!$found instanceof Mark || !$found->isStanding() || ($kind instanceof Kind && $kind !== $found->kind)) {
            throw MarkNotFound::for($mark);
        }

        return $found;
    }

    private function mayRevoke(string $member, Mark $mark): bool
    {
        if ($member === $mark->issuer) {
            return true;
        }

        return Kind::Membership === $mark->kind
            ? $this->policy->mayRecognize($member, SubjectRef::fromKey($mark->claim))
            : $this->policy->mayGrant($member, $mark->subject);
    }

    private function proofOf(Mark $mark): DomainProof
    {
        return new DomainProof($this->proofName, $mark->claim, (string) $mark->proof);
    }

    private function page(int $limit): int
    {
        if ($limit < 1 || $limit > self::MAX_PAGE) {
            throw InvalidMark::because(\sprintf('A limit is 1 to %d.', self::MAX_PAGE));
        }

        return $limit;
    }
}
