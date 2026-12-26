<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\Messenger;

use Override;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler;
use Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\DonationsBundle\Tests\Unit\Fixture\Donors;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Fixture\RecordingMailer;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\Catalogues;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\CommerceFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mailer\Exception\TransportException;

#[CoversClass(SendThankYouHandler::class)]
#[CoversClass(SendTributeNoticeHandler::class)]
final class MailHandlersTest extends TestCase
{
    use AssertsRefusal;

    private InMemoryDonations $donations;

    private Donors $donors;

    private RecordingMailer $mailer;

    #[Override]
    protected function setUp(): void
    {
        $this->donations = new InMemoryDonations();
        $this->donors = new Donors();
        $this->mailer = new RecordingMailer();
    }

    public function testTheDonorIsThanked(): void
    {
        $this->donations->add(Gifts::gift());
        $this->thankYou()(new SendThankYou('A-1#1'));

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('ada@example.org', $this->mailer->sent[0]->getTo()[0]->getAddress());
        self::assertStringContainsString('General fund', (string) $this->mailer->sent[0]->getSubject());
    }

    public function testNobodyToThank(): void
    {
        $this->donations->add(Gifts::gift());
        $this->donors->donor = null;
        $this->thankYou()(new SendThankYou('A-1#1'));
        $this->donors->donor = new Donor(name: 'Ada');
        $this->thankYou()(new SendThankYou('A-1#1'));

        $this->donors->donor = new Donor('ada@example.org');
        $this->donations->change('A-1#1', static function (Donation $donation): void {
            $donation->refund($donation->amount);
        });
        $this->thankYou()(new SendThankYou('A-1#1'));

        self::assertSame([], $this->mailer->sent);
    }

    public function testAGiftNotCommittedYetIsTriedAgain(): void
    {
        self::assertRefused(fn () => $this->thankYou()(new SendThankYou('A-1#1')), 'The donation A-1#1 is not stored yet.');
        self::assertRefused(fn () => $this->notice()(new SendTributeNotice('A-1#1')), 'The donation A-1#1 is not stored yet.');
    }

    public function testThePersonIsToldOnceThenTheirAddressIsDropped(): void
    {
        $this->donations->add($this->tribute());
        $this->notice()(new SendTributeNotice('A-1#1'));
        $this->notice()(new SendTributeNotice('A-1#1'));

        self::assertCount(1, $this->mailer->sent);
        self::assertSame('famille@example.org', $this->mailer->sent[0]->getTo()[0]->getAddress());
        self::assertStringContainsString('Ada Lovelace made a donation to General fund in memory of Jeanne.', (string) $this->mailer->sent[0]->getTextBody());
        self::assertEquals(new Tribute(TributeKind::Memory, 'Jeanne'), $this->donations->find('A-1#1')?->tribute);
    }

    public function testAMailRefusedKeepsTheAddress(): void
    {
        $this->donations->add($this->tribute());
        $this->mailer->isDown = true;

        try {
            $this->notice()(new SendTributeNotice('A-1#1'));
            self::fail('Nothing asks Messenger to try again.');
        } catch (TransportException) {
            self::assertSame('famille@example.org', $this->donations->find('A-1#1')?->tribute?->notify);
        }
    }

    public function testAGiftRefundedTellsNobodyAndDropsTheAddress(): void
    {
        $gift = $this->tribute();
        $gift->refund($gift->amount);

        $this->donations->add($gift);
        $this->donations->add(Gifts::gift('A-2'));
        $this->notice()(new SendTributeNotice('A-1#1'));
        $this->notice()(new SendTributeNotice('A-2#1'));

        self::assertSame([], $this->mailer->sent);
        self::assertNull($this->donations->find('A-1#1')?->tribute?->notify);
    }

    public function testWithoutADirectoryTheDonorIsNotNamed(): void
    {
        $this->donations->add($this->tribute());
        new SendTributeNoticeHandler($this->donations, new CommerceFixture()->funds, new DonationMail(Catalogues::translator()), $this->mailer)(new SendTributeNotice('A-1#1'));

        self::assertStringContainsString('Someone who prefers to stay anonymous', (string) $this->mailer->sent[0]->getTextBody());
    }

    private function tribute(): Donation
    {
        return Gifts::gift(tribute: new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org'));
    }

    private function thankYou(): SendThankYouHandler
    {
        $commerce = new CommerceFixture();

        return new SendThankYouHandler($this->donations, $commerce->funds, $this->donors, new Goals($commerce->funds, $this->donations, $commerce->pledges), new DonationMail(Catalogues::translator()), $this->mailer, new MockClock('2026-12-02T10:00:00Z'));
    }

    private function notice(): SendTributeNoticeHandler
    {
        return new SendTributeNoticeHandler($this->donations, new CommerceFixture()->funds, new DonationMail(Catalogues::translator()), $this->mailer, $this->donors);
    }
}
