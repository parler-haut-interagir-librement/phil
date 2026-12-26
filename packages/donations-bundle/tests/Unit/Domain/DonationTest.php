<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Domain;

use Closure;
use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Donation::class)]
final class DonationTest extends TestCase
{
    use AssertsRefusal;

    public function testAGift(): void
    {
        $tribute = new Tribute(TributeKind::Honour, 'Marc');
        $donation = new Donation('A-1#1', 'general', self::cad(5_000), Frequency::OneTime, 'A-1', 'customer-1', new DateTimeImmutable('2026-12-01T10:00:00Z'), tribute: $tribute, message: 'Bravo', anonymous: true);

        self::assertSame('A-1#1', $donation->id);
        self::assertSame('general', $donation->fund);
        self::assertSame(Frequency::OneTime, $donation->frequency);
        self::assertSame('A-1', $donation->orderNumber);
        self::assertSame('customer-1', $donation->customer);
        self::assertNull($donation->pledge);
        self::assertSame($tribute, $donation->tribute);
        self::assertSame('Bravo', $donation->message);
        self::assertFalse($donation->publicMessage);
        self::assertNull($donation->shownMessage());
        self::assertTrue($donation->anonymous);
        self::assertTrue($donation->refunded()->isZero());
        self::assertSame('CAD', $donation->refunded()->currency->code);
        self::assertSame(5_000, $donation->net()->minorUnits);
    }

    public function testTheDefaults(): void
    {
        $donation = new Donation('A-1#1', 'general', self::cad(5_000), Frequency::OneTime, 'A-1', null, new DateTimeImmutable());

        self::assertNull($donation->tribute);
        self::assertNull($donation->message);
        self::assertFalse($donation->publicMessage);
        self::assertFalse($donation->anonymous);
    }

    public function testAMessageShownPublicly(): void
    {
        $donation = new Donation('A-1#1', 'general', self::cad(5_000), Frequency::OneTime, 'A-1', null, new DateTimeImmutable(), message: 'Bravo', publicMessage: true);

        self::assertSame('Bravo', $donation->shownMessage());
    }

    public function testTheIdentifierOfALine(): void
    {
        self::assertSame('A-1#3', Donation::idFor('A-1', 3));
    }

    public function testThePositionOfItsLine(): void
    {
        $at = new DateTimeImmutable();

        self::assertSame(12, new Donation('A#1#12', 'general', self::cad(1), Frequency::OneTime, 'A#1', null, $at)->position());
        self::assertSame(3, new Donation(Donation::idFor('A-1', 3), 'general', self::cad(1), Frequency::OneTime, 'A-1', null, $at)->position());
        self::assertSame(0, new Donation('A-1', 'general', self::cad(1), Frequency::OneTime, 'A-1', null, $at)->position(), 'An identifier without a line is first.');
    }

    public function testRefunds(): void
    {
        $donation = $this->monthly();

        self::assertSame(1_000, $donation->refund(self::cad(1_000))->minorUnits);
        self::assertSame(4_000, $donation->net()->minorUnits);
        self::assertSame(4_000, $donation->refund(self::cad(9_000))->minorUnits);
        self::assertTrue($donation->net()->isZero());
        self::assertSame(5_000, $donation->refunded()->minorUnits);
        self::assertTrue($donation->refund(self::cad(1))->isZero());
        self::assertTrue($donation->refund(self::cad(-5))->isZero());
        self::assertSame(5_000, $donation->refunded()->minorUnits);
    }

    public function testRestoredWithItsRefunds(): void
    {
        $donation = new Donation('A-1#1', 'general', self::cad(5_000), Frequency::OneTime, 'A-1', null, new DateTimeImmutable(), refunded: self::cad(5_000));

        self::assertTrue($donation->net()->isZero());
    }

    public function testTheLimits(): void
    {
        $donation = new Donation(str_repeat('a', 191), 'general', self::cad(1), Frequency::OneTime, 'A-1', null, new DateTimeImmutable(), message: str_repeat('é', 280));

        self::assertSame(280, mb_strlen((string) $donation->message));
    }

    public function testOneTaxReceiptPerGift(): void
    {
        $donation = self::make();
        self::assertNull($donation->taxReceipt());

        self::assertRefused(static fn () => $donation->recordTaxReceipt(str_repeat('9', 33)), 'The serial number of a tax receipt is 1 to 32 visible ASCII characters.');
        self::assertRefused(static fn () => $donation->recordTaxReceipt(''), 'The serial number');
        self::assertRefused(static fn () => $donation->recordTaxReceipt('2026 1'), 'The serial number');
        self::assertRefused(static fn () => $donation->recordTaxReceipt("2026-1\n"), 'The serial number');
        self::assertRefused(static fn () => $donation->recordTaxReceipt('x 2026-1'), 'The serial number');

        $donation->recordTaxReceipt(str_repeat('9', 32));
        self::assertSame(str_repeat('9', 32), $donation->taxReceipt());
        self::assertRefused(static fn () => $donation->recordTaxReceipt('2026-2'), 'The donation A-1#1 already has the tax receipt '.str_repeat('9', 32).'.');
    }

    public function testTheAddressToTellIsForgotten(): void
    {
        $donation = new Donation('A-1#1', 'general', self::cad(5_000), Frequency::OneTime, 'A-1', 'customer-1', new DateTimeImmutable(), tribute: new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org'));
        $donation->forgetTributeAddress();

        self::assertEquals(new Tribute(TributeKind::Memory, 'Jeanne'), $donation->tribute);

        $kept = $donation->tribute;
        $donation->forgetTributeAddress();
        self::assertSame($kept, $donation->tribute);

        $plain = self::make();
        $plain->forgetTributeAddress();
        self::assertNull($plain->tribute);
    }

    public function testTheDonorIsForgottenAndTheAccountsKept(): void
    {
        $donation = new Donation('A-1#1', 'general', self::cad(5_000), Frequency::OneTime, 'A-1', 'customer-1', new DateTimeImmutable(), tribute: new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org'), message: 'Bravo', publicMessage: true, taxReceipt: '2026-1');
        $donation->forgetDonor();

        self::assertSame([null, null, null, false, true], [$donation->customer, $donation->tribute, $donation->message, $donation->publicMessage, $donation->anonymous]);
        self::assertSame([5_000, 'general', 'A-1', '2026-1'], [$donation->net()->minorUnits, $donation->fund, $donation->orderNumber, $donation->taxReceipt()]);
    }

    /**
     * @param Closure(): Donation $make
     */
    #[DataProvider('refused')]
    public function testRefused(Closure $make, string $message): void
    {
        self::assertRefused($make, $message);
    }

    /**
     * @return iterable<string, array{Closure(): Donation, string}>
     */
    public static function refused(): iterable
    {
        yield 'an empty identifier' => [static fn (): Donation => self::make(id: ''), 'A donation identifier is 1 to 191 bytes.'];
        yield 'an identifier too long' => [static fn (): Donation => self::make(id: str_repeat('a', 192)), 'A donation identifier'];
        yield 'nothing given' => [static fn (): Donation => self::make(amount: 0), 'The donation A-1#1 gives a positive amount.'];
        yield 'a message too long' => [static fn (): Donation => self::make(message: str_repeat('é', 281)), 'The message of the donation A-1#1 is 280 characters at most.'];
        yield 'a monthly gift without its pledge' => [static fn (): Donation => self::make(frequency: Frequency::Monthly), 'names a pledge when it is monthly, and only then'];
        yield 'a one-time gift with a pledge' => [static fn (): Donation => self::make(pledge: Pledge::idFor('A-1', 'general')), 'names a pledge'];
        yield 'a negative refund' => [static fn (): Donation => self::make(refunded: -1), 'What is refunded of the donation A-1#1 is from nothing to its amount.'];
        yield 'a refund above the gift' => [static fn (): Donation => self::make(refunded: 5_001), 'What is refunded'];
    }

    private static function make(string $id = 'A-1#1', int $amount = 5_000, Frequency $frequency = Frequency::OneTime, ?string $pledge = null, ?string $message = null, int $refunded = 0): Donation
    {
        return new Donation($id, 'general', self::cad($amount), $frequency, 'A-1', null, new DateTimeImmutable(), $pledge, message: $message, refunded: self::cad($refunded));
    }

    private function monthly(): Donation
    {
        return new Donation('A-1#1', 'general', self::cad(5_000), Frequency::Monthly, 'A-1', null, new DateTimeImmutable(), Pledge::idFor('A-1', 'general'));
    }

    private static function cad(int $minor): Money
    {
        return Money::of($minor, Currency::of('CAD'));
    }
}
