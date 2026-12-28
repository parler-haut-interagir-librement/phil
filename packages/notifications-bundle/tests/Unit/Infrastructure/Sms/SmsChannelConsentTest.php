<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Infrastructure\Sms;

use Override;
use Phil\NotificationsBundle\Infrastructure\Sms\SmsChannelConsent;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Logs;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Notifier\Recipient\NoRecipient;
use Symfony\Component\Notifier\Recipient\Recipient;

#[CoversClass(SmsChannelConsent::class)]
final class SmsChannelConsentTest extends TestCase
{
    private Consents $consents;

    private Logs $logs;

    #[Override]
    protected function setUp(): void
    {
        $this->consents = new Consents(new InMemoryConsentStore(), new MockClock());
        $this->consents->optOut(PhoneNumber::parse('+15145550142'), ConsentSource::Keyword, 'ARRÊT');

        $this->logs = new Logs();
    }

    #[TestWith(['sms', '+15145550142', null, false])]
    #[TestWith(['sms/twilio', '+1 (514) 555-0142', null, false])]
    #[TestWith(['sms', '514 555-0142', 'CA', false])]
    #[TestWith(['sms', '+15145550143', null, true])]
    #[TestWith(['sms', '514 555-0143', 'CA', true])]
    #[TestWith(['email', '+15145550142', null, true])]
    #[TestWith(['push', '', null, true])]
    public function testANumberThatWithdrewIsNotTexted(string $channel, string $phone, ?string $region, bool $allowed): void
    {
        self::assertSame($allowed, new SmsChannelConsent($this->consents, $region, $this->logs)->allows($channel, new Recipient('ada@example.test', $phone)));
        self::assertSame([], $this->logs->records);
    }

    public function testStartOpensTheChannelAgain(): void
    {
        $this->consents->optIn(PhoneNumber::parse('+15145550142'), ConsentSource::Keyword, 'START');

        self::assertTrue(new SmsChannelConsent($this->consents)->allows('sms', new Recipient('', '+15145550142')));
    }

    /**
     * Such a number cannot be compared with the withdrawals.
     */
    #[TestWith(['514 555-0143'])]
    #[TestWith(['call me'])]
    public function testANumberThatCannotBeReadIsNotTextedAndIsLoggedWithoutBeingShown(string $phone): void
    {
        $contact = new Recipient('ada@example.test', $phone);

        self::assertFalse(new SmsChannelConsent($this->consents)->allows('sms', $contact));
        self::assertFalse(new SmsChannelConsent($this->consents, null, $this->logs)->allows('sms/twilio', $contact));
        self::assertCount(1, $this->logs->records);
        self::assertStringStartsWith('warning: A text was not sent on "sms/twilio"', $this->logs->records[0]);
        self::assertStringNotContainsString($phone, $this->logs->records[0]);
        self::assertStringNotContainsString('ada@', $this->logs->records[0]);
    }

    public function testAContactWithoutANumberIsNotTexted(): void
    {
        self::assertFalse(new SmsChannelConsent($this->consents)->allows('sms', new NoRecipient()));
    }
}
