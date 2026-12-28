<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Override;
use Phil\Phone\PhoneNumber;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\Contract\SubjectPhones;
use Phil\SmsBundle\Domain\ConsentSource;
use Phil\SmsBundle\Domain\ConsentStatus;
use Phil\SmsBundle\Domain\InboundSms;
use Phil\SmsBundle\Infrastructure\Memory\InMemoryConsentStore;
use Phil\SmsBundle\Infrastructure\Privacy\SmsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SmsPrivacy::class)]
final class SmsPrivacyTest extends TestCase
{
    private const string MOBILE = '+33612345678';

    private const string WORK = '+15145550100';

    private const string NEVER_ASKED = '+15145550101';

    private const string OF_ANOTHER = '+15145550102';

    private Consents $consents;

    private SmsPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $this->consents = new Consents(new InMemoryConsentStore(), new MockClock('2026-12-10T12:00:00Z'));
        $this->privacy = new SmsPrivacy(new class implements SubjectPhones {
            #[Override]
            public function phonesOf(string $subject): array
            {
                return 'member-1' === $subject
                    ? array_map(static fn (string $phone): PhoneNumber => PhoneNumber::parse($phone), ['+33612345678', '+33612345678 ext. 12', '+15145550100', '+15145550101'])
                    : [];
            }
        }, $this->consents);

        $this->consents->optIn(PhoneNumber::parse(self::MOBILE), ConsentSource::Application, 'Form of 2026-12-10');
        $this->consents->text(new InboundSms(PhoneNumber::parse(self::WORK), 'STOP', new DateTimeImmutable('2026-12-10T11:59:00Z'), id: 'SM1'), ConsentStatus::OptedOut);
        $this->consents->optIn(PhoneNumber::parse(self::OF_ANOTHER), ConsentSource::Application, 'Form of 2026-12-09');
    }

    public function testTheModule(): void
    {
        self::assertSame('sms', $this->privacy->module()->value);
    }

    public function testTheExportGivesTheConsentsOfEachNumberOnceWithoutTheDigests(): void
    {
        self::assertSame(['consents' => [
            ['phone' => self::MOBILE, 'status' => 'opted_in', 'at' => '2026-12-10T12:00:00+00:00', 'source' => 'application', 'evidence' => 'Form of 2026-12-10', 'message_at' => null],
            ['phone' => self::WORK, 'status' => 'opted_out', 'at' => '2026-12-10T12:00:00+00:00', 'source' => 'keyword', 'evidence' => 'STOP', 'message_at' => '2026-12-10T11:59:00+00:00'],
        ]], $this->privacy->export(DataSubject::fromString('member-1')));
    }

    public function testNothingIsHeldOnSomeoneWithoutANumber(): void
    {
        self::assertSame([], $this->privacy->export(DataSubject::fromString('member-2')));
    }

    /**
     * A number without a record counts as consenting, so the history stays, and a consent that holds is withdrawn.
     */
    public function testTheErasureWithdrawsAConsentThatHoldsAndKeepsTheProof(): void
    {
        $subject = DataSubject::fromString('member-1');
        $report = $this->privacy->erase($subject);

        self::assertSame('sms', $report->module->value);
        self::assertSame(['phil_sms_consent' => ErasureEffect::Survives], $report->effects);

        $history = $this->consents->history(PhoneNumber::parse(self::MOBILE));
        self::assertCount(2, $history);
        self::assertSame([ConsentStatus::OptedOut, ConsentSource::Erasure, SmsPrivacy::ERASURE_EVIDENCE], [$history[1]->status, $history[1]->source, $history[1]->evidence]);
        self::assertCount(1, $this->consents->history(PhoneNumber::parse(self::WORK)), 'already withdrawn');
        self::assertSame([], $this->consents->history(PhoneNumber::parse(self::NEVER_ASKED)), 'nothing is created on a number without a record');
        self::assertFalse($this->consents->isOptedOut(PhoneNumber::parse(self::OF_ANOTHER)));

        self::assertEquals($report, $this->privacy->erase($subject));
        self::assertCount(2, $this->consents->history(PhoneNumber::parse(self::MOBILE)), 'running it again adds nothing');
    }
}
