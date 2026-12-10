<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Application\Port\SubjectAddresses;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Privacy\AbandonedCartPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AbandonedCartPrivacy::class)]
final class AbandonedCartPrivacyTest extends TestCase
{
    private InMemoryWatchedCarts $carts;

    private InMemoryConsentLedger $consents;

    private AbandonedCartPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $this->carts = new InMemoryWatchedCarts();
        $this->consents = new InMemoryConsentLedger();
        $this->privacy = new AbandonedCartPrivacy(new class implements SubjectAddresses {
            #[Override]
            public function addressesOf(string $subject): array
            {
                return match ($subject) {
                    'customer-1' => [EmailAddress::fromString('ann@example.org'), EmailAddress::fromString('ann@work.example')],
                    'customer-3' => [EmailAddress::fromString('cy@example.org')],
                    default => [],
                };
            }
        }, $this->carts, $this->consents, new MockClock('2026-12-10T12:00:00Z'));

        $this->consents->add(new ConsentRecord(EmailAddress::fromString('ann@example.org'), true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Email me one reminder.'));
        $this->consents->add(new ConsentRecord(EmailAddress::fromString('ann@work.example'), false, new DateTimeImmutable('2026-12-08T09:00:00Z'), ConsentSource::Preferences, 'Unticked in my preferences.'));
        $this->consents->add(new ConsentRecord(EmailAddress::fromString('bob@example.org'), true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Email me one reminder.'));

        $reminded = new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z'), CustomerLanguage::fromString('fr_CA'));
        $reminded->remind(new DateTimeImmutable('2026-12-08T20:00:00Z'), 'reopen-hash', new DateTimeImmutable('2026-12-10T20:00:00Z'), 'unsubscribe-hash', new DateTimeImmutable('2027-03-08T20:00:00Z'));
        $reminded->end(WatchEnd::Purchased, new DateTimeImmutable('2026-12-09T08:00:00Z'));

        $this->carts->save($reminded);
        $this->carts->save(new WatchedCart('C-2', EmailAddress::fromString('ann@work.example'), new DateTimeImmutable('2026-12-08T11:00:00Z')));
        $this->carts->save(new WatchedCart('C-3', EmailAddress::fromString('bob@example.org'), new DateTimeImmutable('2026-12-08T11:00:00Z')));
    }

    public function testTheModule(): void
    {
        self::assertSame('abandoned_cart', $this->privacy->module()->value);
    }

    public function testTheExportGivesTheConsentsAndTheCartsOfEveryAddressWithoutTheHashes(): void
    {
        self::assertSame([
            'consents' => [
                ['address' => 'ann@example.org', 'choice' => 'given', 'at' => '2026-12-08T10:00:00+00:00', 'source' => 'checkout', 'wording' => 'Email me one reminder.'],
                ['address' => 'ann@work.example', 'choice' => 'withdrawn', 'at' => '2026-12-08T09:00:00+00:00', 'source' => 'preferences', 'wording' => 'Unticked in my preferences.'],
            ],
            'carts' => [
                [
                    'order' => 'C-1',
                    'address' => 'ann@example.org',
                    'language' => 'fr_CA',
                    'last_activity_at' => '2026-12-08T10:00:00+00:00',
                    'reminded_at' => '2026-12-08T20:00:00+00:00',
                    'reopen_link_until' => '2026-12-10T20:00:00+00:00',
                    'unsubscribe_link_until' => '2027-03-08T20:00:00+00:00',
                    'end' => 'purchased',
                    'ended_at' => '2026-12-09T08:00:00+00:00',
                ],
                [
                    'order' => 'C-2',
                    'address' => 'ann@work.example',
                    'language' => null,
                    'last_activity_at' => '2026-12-08T11:00:00+00:00',
                    'reminded_at' => null,
                    'reopen_link_until' => null,
                    'unsubscribe_link_until' => null,
                    'end' => null,
                    'ended_at' => null,
                ],
            ],
        ], $this->privacy->export(DataSubject::fromString('customer-1')));
    }

    public function testAPersonWithoutAnythingHereHasAnEmptyExport(): void
    {
        self::assertSame([], $this->privacy->export(DataSubject::fromString('customer-2')));
    }

    public function testAPersonWhoseCartsAreGoneHasOnlyTheirConsents(): void
    {
        $this->consents->add(new ConsentRecord(EmailAddress::fromString('cy@example.org'), true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Application, 'Asked by phone.'));

        self::assertSame(['consents'], array_keys($this->privacy->export(DataSubject::fromString('customer-3'))));
    }

    public function testTheErasureDeletesTheCartsOfThePersonOnlyAndCanRunAgain(): void
    {
        $report = $this->privacy->erase(DataSubject::fromString('customer-1'));
        $again = $this->privacy->erase(DataSubject::fromString('customer-1'));

        self::assertSame('abandoned_cart', $report->module->value);
        self::assertSame(['watched carts' => ErasureEffect::Deleted, 'consents' => ErasureEffect::Survives], $report->effects);
        self::assertEquals($report, $again);
        self::assertSame(['consents'], array_keys($this->privacy->export(DataSubject::fromString('customer-1'))));
        self::assertNull($this->carts->find('C-1'));
        self::assertNull($this->carts->find('C-2'));
        self::assertNotNull($this->carts->find('C-3'));
        self::assertNotNull($this->consents->latest(EmailAddress::fromString('bob@example.org')));
    }

    public function testTheErasureWithdrawsAConsentThatStillHoldsOnceAndKeepsTheHistoryAsProof(): void
    {
        $ann = EmailAddress::fromString('ann@example.org');
        $work = EmailAddress::fromString('ann@work.example');

        $this->privacy->erase(DataSubject::fromString('customer-1'));
        $this->privacy->erase(DataSubject::fromString('customer-1'));

        self::assertEquals([
            new ConsentRecord($ann, true, new DateTimeImmutable('2026-12-08T10:00:00Z'), ConsentSource::Checkout, 'Email me one reminder.'),
            new ConsentRecord($ann, false, new DateTimeImmutable('2026-12-10T12:00:00Z'), ConsentSource::Erasure, AbandonedCartPrivacy::ERASURE_WORDING),
        ], $this->consents->history($ann));
        self::assertCount(1, $this->consents->history($work));
        self::assertTrue($this->consents->latest(EmailAddress::fromString('bob@example.org'))?->given);
    }

    public function testTheErasureOfAnAddressWithoutAConsentAddsNoRecord(): void
    {
        $this->privacy->erase(DataSubject::fromString('customer-3'));

        self::assertSame([], $this->consents->history(EmailAddress::fromString('cy@example.org')));
    }
}
