<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Exception\InvalidSubmission;
use Phil\FraudSignals\SubjectKind;
use Phil\FraudSignals\Submission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Submission::class)]
#[CoversClass(InvalidSubmission::class)]
final class SubmissionTest extends TestCase
{
    public function testAnOrderKeepsItsFactsNormalized(): void
    {
        $order = Submission::order(
            email: '  ana@example.org ',
            ip: '203.0.113.7',
            declaredCountry: 'ca',
            billingCountry: 'CA',
            shippingCountry: 'fr',
            cardCountry: 'Us',
            ipCountry: 'de',
            shippingAddress: "  12 rue Sainte-Anne\n ",
            paymentFingerprint: ' fp_1 ',
            cardAttempts: 3,
        );

        self::assertSame(SubjectKind::Order, $order->kind);
        self::assertSame('ana@example.org', $order->email);
        self::assertSame('203.0.113.7', $order->ip);
        self::assertSame('CA', $order->country(CountrySource::Declared));
        self::assertSame('CA', $order->country(CountrySource::Billing));
        self::assertSame('FR', $order->country(CountrySource::Shipping));
        self::assertSame('US', $order->country(CountrySource::Card));
        self::assertSame('DE', $order->country(CountrySource::Ip));
        self::assertSame('12 rue Sainte-Anne', $order->shippingAddress);
        self::assertSame('fp_1', $order->paymentFingerprint);
        self::assertSame(3, $order->cardAttempts);
    }

    public function testEveryFactIsOptional(): void
    {
        $order = Submission::order();

        self::assertNull($order->email);
        self::assertNull($order->ip);
        self::assertNull($order->shippingAddress);
        self::assertNull($order->paymentFingerprint);
        self::assertSame(0, $order->cardAttempts);

        foreach (CountrySource::cases() as $source) {
            self::assertNull($order->country($source));
        }
    }

    public function testBlankFactsAreUnknown(): void
    {
        $order = Submission::order(email: '   ', ip: '', declaredCountry: '', shippingAddress: " \n ", paymentFingerprint: '');

        self::assertNull($order->email);
        self::assertNull($order->ip);
        self::assertNull($order->country(CountrySource::Declared));
        self::assertNull($order->shippingAddress);
        self::assertNull($order->paymentFingerprint);
    }

    public function testASignUpHoldsOnlyItsFacts(): void
    {
        $signUp = Submission::signUp(email: 'ana@example.org', ip: '2001:db8::1', declaredCountry: 'ca', ipCountry: 'fr');

        self::assertSame(SubjectKind::SignUp, $signUp->kind);
        self::assertSame('ana@example.org', $signUp->email);
        self::assertSame('2001:db8::1', $signUp->ip);
        self::assertSame('CA', $signUp->country(CountrySource::Declared));
        self::assertSame('FR', $signUp->country(CountrySource::Ip));
        self::assertNull($signUp->country(CountrySource::Billing));
        self::assertNull($signUp->shippingAddress);
        self::assertNull($signUp->paymentFingerprint);
        self::assertSame(0, $signUp->cardAttempts);
    }

    public function testASignUpRefusesAMalformedFact(): void
    {
        $this->expectException(InvalidSubmission::class);
        $this->expectExceptionMessageIs('The ip country is not an ISO 3166-1 alpha-2 code.');

        Submission::signUp(ipCountry: 'FRA');
    }

    public function testTheCardAttemptsAreBounded(): void
    {
        self::assertSame(1000, Submission::order(cardAttempts: 1000)->cardAttempts);

        foreach ([-1, 1001] as $attempts) {
            try {
                Submission::order(cardAttempts: $attempts);
                self::fail('The card attempts were accepted.');
            } catch (InvalidSubmission $exception) {
                self::assertSame('The card attempts are 0 to 1000.', $exception->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedEmails(): iterable
    {
        yield 'no at' => ['ana.example.org', 'The email address is not of the form local@domain.'];
        yield 'nothing before' => ['@example.org', 'The email address is not of the form local@domain.'];
        yield 'nothing after' => ['ana@', 'The email address is not of the form local@domain.'];
        yield 'a space' => ['ana b@example.org', 'The email address is not of the form local@domain.'];
        yield 'a no-break space' => ["ana\u{00A0}b@example.org", 'The email address is not of the form local@domain.'];
        yield 'not UTF-8' => ["ana\xff@example.org", 'The email address is not valid UTF-8.'];
        yield 'too long' => [str_repeat('a', 243).'@example.org', 'The email address is longer than 254 characters.'];
    }

    #[DataProvider('malformedEmails')]
    public function testAMalformedEmailIsRefusedWithoutItsValue(string $email, string $message): void
    {
        $this->expectException(InvalidSubmission::class);
        $this->expectExceptionMessageIs($message);

        Submission::order(email: $email);
    }

    public function testTheLongestEmailIsKept(): void
    {
        $email = str_repeat('é', 242).'@example.org';

        self::assertSame($email, Submission::order(email: $email)->email);
    }

    public function testAMalformedIpIsRefused(): void
    {
        $this->expectException(InvalidSubmission::class);
        $this->expectExceptionMessageIs('The IP address is neither an IPv4 nor an IPv6 address.');

        Submission::order(ip: '203.0.113');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedCountries(): iterable
    {
        yield 'three letters' => ['CAN'];
        yield 'one letter' => ['C'];
        yield 'a digit' => ['C1'];
        yield 'a newline after' => ["CA\n"];
    }

    #[DataProvider('malformedCountries')]
    public function testAMalformedCountryIsRefused(string $country): void
    {
        $this->expectException(InvalidSubmission::class);
        $this->expectExceptionMessageIs('The shipping country is not an ISO 3166-1 alpha-2 code.');

        Submission::order(shippingCountry: $country);
    }

    public function testTheAddressAndTheFingerprintAreBounded(): void
    {
        self::assertSame(1000, mb_strlen((string) Submission::order(shippingAddress: str_repeat('é', 1000))->shippingAddress));
        self::assertSame(255, \strlen((string) Submission::order(paymentFingerprint: str_repeat('f', 255))->paymentFingerprint));

        try {
            Submission::order(shippingAddress: str_repeat('é', 1001));
            self::fail('The address was accepted.');
        } catch (InvalidSubmission $invalidSubmission) {
            self::assertSame('The shipping address is longer than 1000 characters.', $invalidSubmission->getMessage());
        }

        $this->expectExceptionMessageIs('The payment fingerprint is longer than 255 characters.');

        Submission::order(paymentFingerprint: str_repeat('f', 256));
    }
}
