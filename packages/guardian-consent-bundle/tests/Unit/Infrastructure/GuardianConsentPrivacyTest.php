<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsent\ConsentStatus;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianConsentRights;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers;
use Phil\GuardianConsentBundle\Infrastructure\Privacy\GuardianConsentPrivacy;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Consents;
use Phil\GuardianConsentBundle\Tests\Unit\Support\CountingTransactions;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A member's consents granted through the Doctrine stores, then asked for and erased by phil/privacy-bundle, as the
 * member and as the guardian, who has no account and is named by their address.
 */
#[CoversClass(GuardianConsentPrivacy::class)]
final class GuardianConsentPrivacyTest extends TestCase
{
    private Consents $consents;

    private CountingTransactions $transactions;

    private GuardianConsentPrivacy $privacy;

    protected function setUp(): void
    {
        $this->consents = new Consents()->registered();
        $guardians = new KeyedGuardianIdentifiers('a key of the guardians, long enough for the test');
        $this->transactions = new CountingTransactions();
        $this->privacy = new GuardianConsentPrivacy(
            new GuardianConsentRights($this->consents->minors, $this->consents->requests, $this->consents->proofs),
            $guardians,
            $this->transactions,
        );

        $member = new MemberId(Consents::MEMBER);
        $guardian = new Guardian($guardians->of('parent@example.org'), 'parent@example.org');
        $this->consents->consent->request($member, $guardian, [new Feature('messages')], new NoticeVersion('2026-01'));
        $this->consents->consent->decide($this->consents->notifier->lastToken(), [new Feature('messages')]);
        $this->consents->consent->request($member, $guardian, [new Feature('public-profile')], new NoticeVersion('2026-01'));
    }

    public function testTheModuleIsNamed(): void
    {
        self::assertSame('guardian_consent', $this->privacy->module()->value);
    }

    public function testTheMemberGetsWhatIsKeptAboutThem(): void
    {
        $export = $this->privacy->export(DataSubject::fromString(Consents::MEMBER));

        self::assertSame(['member'], array_keys($export));
        self::assertIsArray($export['member']);
        self::assertSame(['minor', 'requests', 'proofs'], array_keys($export['member']));
    }

    public function testAGuardianNamedByTheirAddressGetsTheRequestsSentToThem(): void
    {
        $export = $this->privacy->export(DataSubject::fromString('parent@example.org'));

        self::assertSame(['guardian'], array_keys($export));
        self::assertIsArray($export['guardian']);
        $requests = $export['guardian']['requests'] ?? null;
        self::assertIsArray($requests);
        self::assertIsArray($requests[0] ?? null);
        self::assertSame('parent@example.org', $requests[0]['guardian_email'] ?? null);
        self::assertSame([], $this->privacy->export(DataSubject::fromString('nobody@example.org')));
    }

    public function testTheMemberIsErasedInOneTransaction(): void
    {
        $report = $this->privacy->erase(DataSubject::fromString(Consents::MEMBER));

        self::assertSame('guardian_consent', $report->module->value);
        self::assertSame([
            'phil_guardian_consent_minor' => ErasureEffect::Deleted,
            'phil_guardian_consent_request' => ErasureEffect::Deleted,
            'phil_guardian_consent_proof' => ErasureEffect::Redacted,
        ], $report->effects);
        self::assertSame(1, $this->transactions->runs);
        self::assertSame([], $this->privacy->export(DataSubject::fromString(Consents::MEMBER)));
        self::assertSame(ConsentStatus::NotRequired, $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature('messages')));

        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString(Consents::MEMBER)));
    }

    public function testAGuardianErasedByTheirAddressNoLongerNamedInTheMembersProofs(): void
    {
        $this->privacy->erase(DataSubject::fromString('Parent@Example.org'));

        self::assertSame([], $this->privacy->export(DataSubject::fromString('parent@example.org')));
        self::assertSame(ConsentStatus::Granted, $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature('messages')));
        self::assertSame(ConsentStatus::Refused, $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature('public-profile')));
    }
}
