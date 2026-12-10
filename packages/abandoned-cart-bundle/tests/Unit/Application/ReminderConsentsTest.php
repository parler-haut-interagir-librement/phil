<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReminderConsents::class)]
#[CoversClass(InMemoryConsentLedger::class)]
final class ReminderConsentsTest extends TestCase
{
    private ReminderConsents $consents;

    private EmailAddress $ann;

    #[Override]
    protected function setUp(): void
    {
        $this->consents = new ReminderConsents(new InMemoryConsentLedger());
        $this->ann = EmailAddress::fromString('ann@example.org');
    }

    public function testAnAddressWithoutARecordHasNotConsented(): void
    {
        self::assertFalse($this->consents->allows($this->ann));
        self::assertSame([], $this->consents->history($this->ann));
    }

    public function testConsentGivenAllowsUntilWithdrawn(): void
    {
        $this->consents->give($this->ann, ConsentSource::Checkout, 'Remind me of my cart.', new DateTimeImmutable('2026-12-01T10:00:00Z'));

        self::assertTrue($this->consents->allows($this->ann));
        self::assertTrue($this->consents->allows(EmailAddress::fromString('ann@EXAMPLE.org')));
        self::assertFalse($this->consents->allows(EmailAddress::fromString('bob@example.org')));

        $this->consents->withdraw($this->ann, ConsentSource::Unsubscribe, 'Unsubscribe link.', new DateTimeImmutable('2026-12-02T10:00:00Z'));

        self::assertFalse($this->consents->allows($this->ann));
    }

    public function testEveryChangeIsKeptTheOldestFirstAWithdrawalRepeatedToo(): void
    {
        $this->consents->give($this->ann, ConsentSource::Checkout, 'Remind me of my cart.', new DateTimeImmutable('2026-12-01T10:00:00Z'));
        $this->consents->withdraw($this->ann, ConsentSource::Unsubscribe, 'First click.', new DateTimeImmutable('2026-12-02T10:00:00Z'));
        $this->consents->withdraw($this->ann, ConsentSource::Unsubscribe, 'Second click.', new DateTimeImmutable('2026-12-03T10:00:00Z'));

        $history = $this->consents->history($this->ann);

        self::assertSame(['Remind me of my cart.', 'First click.', 'Second click.'], array_map(static fn (ConsentRecord $record): string => $record->wording, $history));
        self::assertSame([true, false, false], array_map(static fn (ConsentRecord $record): bool => $record->given, $history));
    }

    public function testConsentGivenAgainAllowsAgain(): void
    {
        $this->consents->give($this->ann, ConsentSource::Checkout, 'Remind me.', new DateTimeImmutable('2026-12-01T10:00:00Z'));
        $this->consents->withdraw($this->ann, ConsentSource::Preferences, 'Unticked.', new DateTimeImmutable('2026-12-02T10:00:00Z'));
        $this->consents->give($this->ann, ConsentSource::Preferences, 'Ticked again.', new DateTimeImmutable('2026-12-03T10:00:00Z'));

        self::assertTrue($this->consents->allows($this->ann));
    }
}
