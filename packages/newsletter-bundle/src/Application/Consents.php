<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use Phil\NewsletterBundle\Domain\Contract\ConsentRepository;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Psr\Clock\ClockInterface;

/**
 * The proof of the consents: what an address agreed to receive on a site, and the deletion of the histories nobody may
 * ask for any more.
 */
final readonly class Consents
{
    /** The prescription of CASL's violations (s. 23), and of the personal actions of the Civil Code of Québec (art. 2925). */
    public const int MIN_PROOF_YEARS = 3;

    public function __construct(
        private ConsentRepository $consents,
        private ClockInterface $clock,
        private int $proofYears = self::MIN_PROOF_YEARS,
    ) {
        if ($proofYears < self::MIN_PROOF_YEARS) {
            throw InvalidNewsletterValue::because(\sprintf('The proof of a consent is kept %d years at least after its withdrawal.', self::MIN_PROOF_YEARS));
        }
    }

    /**
     * @param string $email the address, erased since or not
     *
     * @return list<ConsentRecord> every record of the address, the oldest first
     */
    public function history(Site $site, string $email): array
    {
        return $this->consents->history($site, Subscriber::keyOf($email));
    }

    /**
     * Deletes the histories whose consent was withdrawn longer ago than the proof is kept.
     *
     * @param int $limit how many are deleted at most, one at least
     *
     * @return int how many histories were deleted
     */
    public function purge(int $limit): int
    {
        return $this->consents->purgeWithdrawnBefore($this->clock->now()->modify(\sprintf('-%d years', $this->proofYears)), max(1, $limit));
    }
}
