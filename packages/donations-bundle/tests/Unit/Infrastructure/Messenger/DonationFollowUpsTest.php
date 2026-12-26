<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\Messenger;

use DateTimeImmutable;
use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\Messenger\DonationFollowUps;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Fixture\RecordingBus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(DonationFollowUps::class)]
#[CoversClass(SendThankYou::class)]
#[CoversClass(SendTributeNotice::class)]
#[CoversClass(IssueTaxReceipt::class)]
final class DonationFollowUpsTest extends TestCase
{
    /**
     * @param list<object> $expected
     */
    #[DataProvider('options')]
    public function testWhatIsAskedFor(bool $thankYou, bool $notice, bool $receipt, ?string $notify, array $expected): void
    {
        $bus = new RecordingBus();
        new DonationFollowUps($bus, $this->donations($notify), $thankYou, $notice, $receipt)($this->received());

        self::assertEquals($expected, $bus->messages);
    }

    /**
     * @return iterable<string, array{bool, bool, bool, ?string, list<object>}>
     */
    public static function options(): iterable
    {
        yield 'everything' => [true, true, true, 'famille@example.org', [new SendThankYou('A-1#1'), new SendTributeNotice('A-1#1'), new IssueTaxReceipt('A-1#1')]];
        yield 'nobody to tell' => [true, true, true, null, [new SendThankYou('A-1#1'), new IssueTaxReceipt('A-1#1')]];
        yield 'the thank-you alone' => [true, false, false, 'famille@example.org', [new SendThankYou('A-1#1')]];
        yield 'the notice alone' => [false, true, false, 'famille@example.org', [new SendTributeNotice('A-1#1')]];
        yield 'the receipt alone' => [false, false, true, 'famille@example.org', [new IssueTaxReceipt('A-1#1')]];
        yield 'nothing' => [false, false, false, 'famille@example.org', []];
    }

    public function testAGiftNotStoredTellsNobody(): void
    {
        $bus = new RecordingBus();
        new DonationFollowUps($bus, new InMemoryDonations(), false, true, false)($this->received());

        self::assertSame([], $bus->messages);
    }

    public function testAQueueThatIsDownIsLoggedAndThePaymentGoesOn(): void
    {
        $bus = new RecordingBus();
        $bus->isDown = true;

        $logger = $this->createMock(LoggerInterface::class);
        $logged = [];
        $logger->expects(self::exactly(3))->method('error')->willReturnCallback(static function (string $message, array $context) use (&$logged): void {
            $logged[] = [$message, $context['message'], $context['donation'], $context['exception'] instanceof RuntimeException];
        });

        new DonationFollowUps($bus, $this->donations('famille@example.org'), true, true, true, $logger)($this->received());
        new DonationFollowUps($bus, $this->donations(null), true, true, true)($this->received());

        self::assertSame(['What follows a donation could not be asked for.', SendThankYou::class, 'A-1#1', true], $logged[0]);
    }

    private function donations(?string $notify): InMemoryDonations
    {
        $donations = new InMemoryDonations();
        $donations->add(Gifts::gift(tribute: new Tribute(TributeKind::Honour, 'Jeanne', $notify)));

        return $donations;
    }

    private function received(): DonationReceived
    {
        return new DonationReceived('A-1#1', 'general', 'A-1', null, false, new DateTimeImmutable('2026-12-01T10:00:00Z'));
    }
}
