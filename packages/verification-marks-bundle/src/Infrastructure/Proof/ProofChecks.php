<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Proof;

use DateInterval;
use Phil\VerificationMarks\Contract\VerificationMarksStoreInterface;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\DomainName;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\ChallengeNotFound;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Exception\ProofNotFound;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarks\WebAddress;
use Phil\VerificationMarksBundle\Application\Contract\ExpiredChallengesInterface;
use Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;
use Phil\VerificationMarksBundle\Application\RecheckReport;
use Psr\Clock\ClockInterface;

/**
 * The proofs the library leaves to the application, fetched here: the page of a site through phil/safe-http, the TXT
 * records of a domain through the resolver, the file of a domain through phil/safe-http again; then handed to
 * `VerificationMarks`, which alone decides.
 *
 * A proof that cannot be read at all gives no mark and revokes none, until it stays unreadable past the grace period
 * after the recheck was due: a site gone for good, its name expired, must not keep its mark forever.
 */
final readonly class ProofChecks
{
    public const string DEFAULT_AFTER = 'P30D';

    public const string DEFAULT_GRACE = 'P14D';

    public const int DEFAULT_BATCH = 100;

    private DateInterval $after;

    private DateInterval $lostAfter;

    /**
     * @param string $after how long after its last check a link or a domain is checked again, an ISO 8601 duration
     * @param string $grace how long past that a proof still unreadable is taken as lost, an ISO 8601 duration
     * @param int    $batch how many marks one round checks, 1 to `VerificationMarks::MAX_PAGE`
     */
    public function __construct(
        private VerificationMarks $marks,
        private VerificationMarksStoreInterface $store,
        private SafeProofReader $reader,
        private TxtRecordsInterface $dns,
        private ClockInterface $clock,
        string $after = self::DEFAULT_AFTER,
        string $grace = self::DEFAULT_GRACE,
        private int $batch = self::DEFAULT_BATCH,
    ) {
        $this->after = new DateInterval($after);
        $this->lostAfter = new DateInterval($grace);
    }

    /**
     * Fetches the site's page and confirms the link when it links back to the profile.
     *
     * @throws InvalidMark      when an address is not an absolute http or https address
     * @throws ProofUnreachable when the site cannot be read
     * @throws ProofNotFound    when the page holds no link back
     * @throws MarkLimitReached when the subject holds the most standing marks already
     */
    public function confirmLink(SubjectRef $subject, string $profileUrl, string $siteUrl): Mark
    {
        $site = WebAddress::of($siteUrl, 'The site address');
        WebAddress::of($profileUrl, 'The profile address');

        return $this->marks->confirmLink($subject, $profileUrl, $site, $this->reader->page($site));
    }

    /**
     * The challenge of the domain still waiting for its proof, to show the subject what to publish.
     *
     * @throws InvalidMark when the domain is not a domain name
     */
    public function pendingChallenge(SubjectRef $subject, string $domain): ?DomainChallenge
    {
        $challenge = $this->store->findChallenge($subject, DomainName::of($domain));

        return $challenge instanceof DomainChallenge && !$challenge->isExpiredAt($this->clock->now()) ? $challenge : null;
    }

    /**
     * Reads the TXT records and the file of the pending challenge, and confirms the domain when one holds its value.
     *
     * @throws InvalidMark       when the domain is not a domain name
     * @throws ChallengeNotFound when no challenge is pending, or it expired
     * @throws ProofUnreachable  when neither the records nor the file can be read
     * @throws ProofNotFound     when neither holds the value
     * @throws MarkLimitReached  when the subject holds the most standing marks already
     */
    public function confirmDomain(SubjectRef $subject, string $domain): Mark
    {
        $challenge = $this->pendingChallenge($subject, $domain);

        if (!$challenge instanceof DomainChallenge) {
            // The library tells the missing challenge apart from the expired one.
            return $this->marks->confirmDomain($subject, $domain);
        }

        [$records, $body, $unreadable] = $this->read($challenge->proof);

        if ($unreadable && !$challenge->proof->isFoundIn($records, $body)) {
            throw ProofUnreachable::domain($challenge->proof->domain);
        }

        return $this->marks->confirmDomain($subject, $domain, $records, $body);
    }

    /**
     * Checks again the links and domains whose last check is older than the period, the oldest first, at most a batch,
     * after removing the domain challenges past their expiry when the store can.
     */
    public function recheckDue(): RecheckReport
    {
        $now = $this->clock->now();
        $expired = $this->store instanceof ExpiredChallengesInterface ? $this->store->purgeExpiredChallenges($now) : 0;
        $due = $now->sub($this->after);
        $lostBefore = $due->sub($this->lostAfter);
        $confirmed = 0;
        $revoked = 0;
        $unreachable = 0;

        foreach ($this->marks->dueForRecheck($due, $this->batch) as $mark) {
            $checked = $this->recheck($mark, $mark->checkedAt < $lostBefore);

            if (!$checked instanceof Mark) {
                ++$unreachable;
            } elseif ($checked->isStanding()) {
                ++$confirmed;
            } else {
                ++$revoked;
            }
        }

        return new RecheckReport($confirmed, $revoked, $unreachable, $expired);
    }

    /**
     * The mark checked again, or null when its proof could not be read and is not yet taken as lost.
     */
    private function recheck(Mark $mark, bool $lost): ?Mark
    {
        if (Kind::Link === $mark->kind) {
            try {
                $html = $this->reader->page($mark->claim);
            } catch (ProofUnreachable) {
                return $lost ? $this->marks->recheckLink($mark->id, '') : null;
            }

            return $this->marks->recheckLink($mark->id, $html);
        }

        $proof = $this->marks->domainProofOf($mark->id);
        [$records, $body, $unreadable] = $this->read($proof);

        if ($unreadable && !$lost && !$proof->isFoundIn($records, $body)) {
            return null;
        }

        return $this->marks->recheckDomain($mark->id, $records, $body);
    }

    /**
     * The TXT records and the file of a proof, and whether either could not be read: a proof not found in what was read
     * may then be in what was not. The file is not fetched when a record holds the value already.
     *
     * @return array{list<string>, ?string, bool}
     */
    private function read(DomainProof $proof): array
    {
        try {
            $records = $this->dns->txt($proof->recordName());
            $unreadable = false;
        } catch (ProofUnreachable) {
            $records = [];
            $unreadable = true;
        }

        if ($proof->isFoundIn($records)) {
            return [$records, null, $unreadable];
        }

        try {
            $body = $this->reader->file($proof);
        } catch (ProofUnreachable) {
            $body = null;
            $unreadable = true;
        }

        return [$records, $body, $unreadable];
    }
}
