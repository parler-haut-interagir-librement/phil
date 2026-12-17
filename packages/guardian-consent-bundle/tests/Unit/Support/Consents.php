<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Doctrine\ORM\EntityManagerInterface;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\TokenHasher;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineTransactions;
use Symfony\Component\Clock\MockClock;

/**
 * The library on the bundle's Doctrine stores, on a clock the tests move: `member-1` is 12 on 2026-06-01, and reaches
 * the age of consent in Québec on 2028-03-10.
 */
final readonly class Consents
{
    public const string MEMBER = 'member-1';

    public const string BIRTH_DATE = '2014-03-10';

    public EntityManagerInterface $entities;

    public MockClock $clock;

    public RecordingNotifier $notifier;

    public GuardianConsent $consent;

    public DoctrineMinorStore $minors;

    public DoctrineRequestStore $requests;

    public DoctrineProofStore $proofs;

    public function __construct()
    {
        $this->entities = Database::entityManager();
        $this->clock = new MockClock('2026-06-01 10:00:00 UTC');
        $this->notifier = new RecordingNotifier();
        $this->minors = new DoctrineMinorStore($this->entities);
        $this->requests = new DoctrineRequestStore($this->entities);
        $this->proofs = new DoctrineProofStore($this->entities);
        $this->consent = new GuardianConsent(
            $this->minors,
            $this->requests,
            $this->proofs,
            $this->notifier,
            new TokenHasher('a key of the confirmation tokens, long enough'),
            $this->clock,
            transactions: new DoctrineTransactions($this->entities),
        );
    }

    public function registered(): self
    {
        $this->consent->register(new MemberId(self::MEMBER), CalendarDate::fromString(self::BIRTH_DATE));

        return $this;
    }
}
