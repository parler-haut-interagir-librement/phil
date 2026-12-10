<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentRecord;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConsentRecord::class)]
final class ConsentRecordTest extends TestCase
{
    public function testARecordKeepsWhatTheCustomerAgreedTo(): void
    {
        $at = new DateTimeImmutable('2026-12-08T10:00:00Z');
        $record = new ConsentRecord(EmailAddress::fromString('ann@example.org'), true, $at, ConsentSource::Checkout, 'Remind me of my cart.');

        self::assertSame('ann@example.org', $record->address->value);
        self::assertTrue($record->given);
        self::assertSame($at, $record->at);
        self::assertSame(ConsentSource::Checkout, $record->source);
        self::assertSame('Remind me of my cart.', $record->wording);
    }

    public function testTheLongestWordingIsTaken(): void
    {
        self::assertSame(2_000, mb_strlen($this->record(str_repeat('é', 2_000))->wording));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedWordings(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [" \n\t"];
        yield 'one character too long' => [str_repeat('é', 2_001)];
        yield 'not UTF-8' => ["\xFF\xFE"];
    }

    #[DataProvider('refusedWordings')]
    public function testAWordingEmptyTooLongOrNotUtf8IsRefused(string $wording): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs('The wording of a consent record is UTF-8 text of 1 to 2000 characters.');

        $this->record($wording);
    }

    public function testAnUnsubscribeLinkNeverGivesConsent(): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs('An unsubscribe link withdraws consent; it never gives it.');

        new ConsentRecord(EmailAddress::fromString('ann@example.org'), true, new DateTimeImmutable(), ConsentSource::Unsubscribe, 'Unsubscribe.');
    }

    public function testAnUnsubscribeLinkWithdrawsConsent(): void
    {
        $record = new ConsentRecord(EmailAddress::fromString('ann@example.org'), false, new DateTimeImmutable(), ConsentSource::Unsubscribe, 'Unsubscribe.');

        self::assertFalse($record->given);
    }

    private function record(string $wording): ConsentRecord
    {
        return new ConsentRecord(EmailAddress::fromString('ann@example.org'), true, new DateTimeImmutable(), ConsentSource::Preferences, $wording);
    }
}
