<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\ReceiptEmail;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Receipt;
use Phil\CommerceBundle\Domain\Repository\ReceiptRepository;
use Phil\CommerceBundle\Domain\ValueObject\Issuer;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\DonationPaymentReceipts;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\CommerceFixture;
use Phil\ReceiptEmail\Application\Port\PaymentReceiptSource;
use Phil\ReceiptEmail\Domain\ValueObject\PaymentReceipt;
use Phil\ReceiptEmail\Domain\ValueObject\ReceiptLine;
use Phil\ReceiptEmail\Infrastructure\Commerce\CommercePaymentReceipts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DonationPaymentReceipts::class)]
final class DonationPaymentReceiptsTest extends TestCase
{
    public function testWhatTheDonorWroteAboutSomeoneElseIsLeftOut(): void
    {
        $receipts = $this->receipts([
            'donation:general:one_time' => ['amount' => '2500', 'tribute' => 'memory', 'tribute_name' => 'Jeanne', 'tribute_notify' => 'famille@example.org', 'message' => 'Merci', 'anonymous' => 'yes'],
            'donation_tip:general' => ['amount' => '250'],
        ]);
        $plain = new CommercePaymentReceipts($receipts)->find('R-1') ?? self::fail();
        $shown = new DonationPaymentReceipts(new CommercePaymentReceipts($receipts), $receipts)->find('R-1') ?? self::fail();

        self::assertCount(6, $plain->lines[0]->options);
        self::assertSame([['Amount: 25.00 CAD', 'Anonymous: Yes', 'Made: In memory of'], ['Amount: 2.50 CAD']], array_map(static fn (ReceiptLine $line): array => $line->options, $shown->lines));
        self::assertEquals(
            [$plain->document, $plain->number, $plain->orderNumber, $plain->creditedReceipt, $plain->issuedAt, $plain->issuer, $plain->taxNumbers, $plain->charges, $plain->taxes, $plain->itemsTotal, $plain->total],
            [$shown->document, $shown->number, $shown->orderNumber, $shown->creditedReceipt, $shown->issuedAt, $shown->issuer, $shown->taxNumbers, $shown->charges, $shown->taxes, $shown->itemsTotal, $shown->total],
        );
        self::assertEquals([$plain->lines[0]->description, $plain->lines[0]->quantity, $plain->lines[0]->amount], [$shown->lines[0]->description, $shown->lines[0]->quantity, $shown->lines[0]->amount]);
    }

    public function testAReceiptWithoutAGiftIsLeftAsItIs(): void
    {
        $receipts = $this->receipts(['donation_tip:general' => ['amount' => '250']]);
        $source = new CommercePaymentReceipts($receipts);

        $receipt = $source->find('R-1');
        $always = self::createStub(PaymentReceiptSource::class);
        $this->assertInstanceOf(PaymentReceipt::class, $receipt);
        $always->method('find')->willReturn($receipt);

        self::assertSame($receipt, new DonationPaymentReceipts($always, $receipts)->find('R-1'));
        self::assertSame($receipt, new DonationPaymentReceipts($always, $receipts)->find('R-9'), 'Commerce does not know this one.');
    }

    public function testAReceiptTheApplicationDoesNotGiveIsNone(): void
    {
        $receipts = $this->receipts(['donation:general:one_time' => ['amount' => '2500', 'message' => 'Un secret']]);

        self::assertNull(new DonationPaymentReceipts(self::createStub(PaymentReceiptSource::class), $receipts)->find('R-1'));
    }

    public function testTheOptionsOfAnotherLineStay(): void
    {
        $receipts = $this->issued(new CommerceFixture()->foreign('A-1', 'product:card', ['message' => 'Bonne fête']));

        self::assertSame(['Message: Bonne fête'], new DonationPaymentReceipts(new CommercePaymentReceipts($receipts), $receipts)->find('R-1')?->lines[0]->options);
    }

    /**
     * @param array<string, array<string, string>> $lines
     */
    private function receipts(array $lines): ReceiptRepository
    {
        return $this->issued(new CommerceFixture()->order('A-1', $lines));
    }

    private function issued(Order $order): ReceiptRepository
    {
        $order->place(new DateTimeImmutable('2026-12-01T10:00:00Z'));

        $receipt = Receipt::issue('R-1', $order, Issuer::of('Relief Fund', ['1 Charity Lane'], []), new DateTimeImmutable('2026-12-01T10:00:00Z'));
        $receipts = self::createStub(ReceiptRepository::class);
        $receipts->method('find')->willReturnCallback(static fn (string $number): ?Receipt => 'R-1' === $number ? $receipt : null);

        return $receipts;
    }
}
