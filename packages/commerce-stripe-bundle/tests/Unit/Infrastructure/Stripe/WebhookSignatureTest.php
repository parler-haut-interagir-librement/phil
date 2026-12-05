<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Stripe;

use InvalidArgumentException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookSignature::class)]
final class WebhookSignatureTest extends TestCase
{
    private const string PAYLOAD = '{"id":"evt_1QTestEvent0001","object":"event"}';

    public function testAValidSignature(): void
    {
        $this->expectNotToPerformAssertions();

        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD));
    }

    public function testATimestampAtTheEdgesOfTheTolerance(): void
    {
        $this->expectNotToPerformAssertions();

        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 300));
        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW + 300));
    }

    public function testAnExpiredSignature(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('The timestamp of a Stripe notification is out of the tolerance.');

        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 301));
    }

    public function testASignatureFromTheFuture(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('The timestamp of a Stripe notification is out of the tolerance.');

        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW + 301));
    }

    public function testAnotherTolerance(): void
    {
        $signature = new WebhookSignature([FakeStripe::WEBHOOK_SECRET], FakeStripe::clock(), 60);
        $signature->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 60));

        $this->expectException(InvalidNotification::class);

        $signature->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 61));
    }

    public function testAForgedBody(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('No signature of the Stripe notification verifies.');

        $this->signature()->verify(self::PAYLOAD.' ', FakeStripe::sign(self::PAYLOAD));
    }

    public function testAnotherSecret(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('No signature of the Stripe notification verifies.');

        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, 'whsec_AnAttackerChoseThisSecret00'));
    }

    public function testATimestampChangedAfterSigning(): void
    {
        $headers = FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 10);
        $headers[WebhookSignature::HEADER][0] = str_replace('t='.(FakeStripe::NOW - 10), 't='.FakeStripe::NOW, $headers[WebhookSignature::HEADER][0]);

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('No signature of the Stripe notification verifies.');

        $this->signature()->verify(self::PAYLOAD, $headers);
    }

    public function testTheNextSecretWhileItIsRolled(): void
    {
        $signature = new WebhookSignature([FakeStripe::WEBHOOK_SECRET, FakeStripe::NEXT_SECRET], FakeStripe::clock());

        $signature->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD));
        $signature->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, FakeStripe::NEXT_SECRET));

        $this->expectException(InvalidNotification::class);

        new WebhookSignature([FakeStripe::WEBHOOK_SECRET], FakeStripe::clock())->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, FakeStripe::NEXT_SECRET));
    }

    public function testAHeaderWithTwoSignaturesOneOfThemValid(): void
    {
        $valid = hash_hmac('sha256', FakeStripe::NOW.'.'.self::PAYLOAD, FakeStripe::WEBHOOK_SECRET);
        $other = hash_hmac('sha256', FakeStripe::NOW.'.'.self::PAYLOAD, FakeStripe::NEXT_SECRET);

        $this->expectNotToPerformAssertions();

        $this->signature()->verify(self::PAYLOAD, [WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.$other.',v1='.$valid.',v0=6ffbb59b2300aae63f272406069a9788598b792a944a07aba816edb039989a39']]);
        $this->signature()->verify(self::PAYLOAD, [WebhookSignature::HEADER => ['t='.FakeStripe::NOW.', v1='.$valid.', v1='.$other]]);
    }

    public function testAnEmptySecretIsLeftOut(): void
    {
        $this->expectNotToPerformAssertions();

        new WebhookSignature(['', null, FakeStripe::WEBHOOK_SECRET], FakeStripe::clock())->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD));
    }

    /**
     * @param array<string, list<string>> $headers
     */
    #[DataProvider('malformedHeaders')]
    public function testAMalformedHeader(array $headers, string $message): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->signature()->verify(self::PAYLOAD, $headers);
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, string}>
     */
    public static function malformedHeaders(): iterable
    {
        $valid = hash_hmac('sha256', FakeStripe::NOW.'.'.self::PAYLOAD, FakeStripe::WEBHOOK_SECRET);
        $one = 'A Stripe notification carries one Stripe-Signature header.';
        $timestamp = 'A Stripe-Signature header carries one timestamp, in seconds.';
        $parts = 'A Stripe-Signature header carries a timestamp and one to eight v1 signatures.';

        yield 'no header' => [[], $one];
        yield 'an empty header list' => [[WebhookSignature::HEADER => []], $one];
        yield 'two headers' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.$valid, 't='.FakeStripe::NOW.',v1='.$valid]], $one];
        yield 'a header too long' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.$valid.str_repeat(',x=y', 1100)]], $one];
        yield 'no timestamp' => [[WebhookSignature::HEADER => ['v1='.$valid]], $parts];
        yield 'no signature' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW]], $parts];
        yield 'only a v0 signature' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v0='.$valid]], $parts];
        yield 'a signature in capitals' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.strtoupper($valid)]], $parts];
        yield 'a short signature' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.substr($valid, 1)]], $parts];
        yield 'nine signatures' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.str_repeat(',v1='.$valid, 9)]], $parts];
        yield 'two timestamps' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',t='.FakeStripe::NOW.',v1='.$valid]], $timestamp];
        yield 'a timestamp in milliseconds' => [[WebhookSignature::HEADER => ['t=1795176000000000,v1='.$valid]], $timestamp];
        yield 'a negative timestamp' => [[WebhookSignature::HEADER => ['t=-1,v1='.$valid]], $timestamp];
        yield 'a timestamp with a leading zero' => [[WebhookSignature::HEADER => ['t=0'.FakeStripe::NOW.',v1='.$valid]], $timestamp];
        yield 'an empty timestamp' => [[WebhookSignature::HEADER => ['t=,v1='.$valid]], $timestamp];
        yield 'a timestamp with an equals sign' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.'=1,v1='.$valid]], $timestamp];
        yield 'a signature with a prefix' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1=x'.$valid]], $parts];
        yield 'a signature with a suffix' => [[WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.$valid.'x']], $parts];
    }

    public function testEightSignaturesAreRead(): void
    {
        $valid = hash_hmac('sha256', FakeStripe::NOW.'.'.self::PAYLOAD, FakeStripe::WEBHOOK_SECRET);

        $this->expectNotToPerformAssertions();

        $this->signature()->verify(self::PAYLOAD, [WebhookSignature::HEADER => ['t='.FakeStripe::NOW.str_repeat(',v1='.str_repeat('0', 64), 7).',v1='.$valid]]);
    }

    public function testAnItemWithoutValueIsSkipped(): void
    {
        $valid = hash_hmac('sha256', FakeStripe::NOW.'.'.self::PAYLOAD, FakeStripe::WEBHOOK_SECRET);

        $this->expectNotToPerformAssertions();

        $this->signature()->verify(self::PAYLOAD, [WebhookSignature::HEADER => ['t='.FakeStripe::NOW.',v1='.$valid.',v1']]);
    }

    public function testAHeaderAtTheLimit(): void
    {
        $header = FakeStripe::sign(self::PAYLOAD)[WebhookSignature::HEADER][0].',x=';
        $header .= str_repeat('y', 4096 - \strlen($header));

        $this->expectNotToPerformAssertions();

        $this->signature()->verify(self::PAYLOAD, [WebhookSignature::HEADER => [$header]]);
    }

    public function testATimestampOfTwelveDigits(): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('out of the tolerance');

        $this->signature()->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: 999_999_999_999));
    }

    public function testAPayloadTooLarge(): void
    {
        $payload = str_repeat(' ', WebhookSignature::MAX_PAYLOAD + 1);

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('A Stripe notification is 1 MiB at most.');

        $this->signature()->verify($payload, FakeStripe::sign($payload));
    }

    public function testAPayloadAtTheLimit(): void
    {
        $payload = str_repeat(' ', WebhookSignature::MAX_PAYLOAD);

        $this->expectNotToPerformAssertions();

        $this->signature()->verify($payload, FakeStripe::sign($payload));
    }

    public function testPresent(): void
    {
        self::assertTrue(WebhookSignature::present(FakeStripe::sign(self::PAYLOAD)));
        self::assertFalse(WebhookSignature::present([WebhookSignature::HEADER => []]));
        self::assertFalse(WebhookSignature::present(['x-fake-terminal-signature' => ['abc']]));
    }

    /**
     * @param list<?string> $secrets
     */
    #[DataProvider('refusedSecrets')]
    public function testRefusedSecrets(array $secrets, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        new WebhookSignature($secrets, FakeStripe::clock());
    }

    /**
     * @return iterable<string, array{list<?string>, string}>
     */
    public static function refusedSecrets(): iterable
    {
        $count = 'A webhook endpoint is verified with one to four signing secrets.';
        $shape = 'A Stripe signing secret starts with "whsec_"';

        yield 'none' => [[], $count];
        yield 'only empty ones' => [['', null], $count];
        yield 'five' => [array_fill(0, 5, FakeStripe::WEBHOOK_SECRET), $count];
        yield 'a secret key' => [[FakeStripe::SECRET_KEY], $shape];
        yield 'too short' => [['whsec_123456789012345'], $shape];
        yield 'a space' => [['whsec_TestSigning SecretOfTheEndpoint'], $shape];
        yield 'a prefix' => [['xwhsec_TestSigningSecretOfTheEndpoint'], $shape];
        yield 'a line break at the end' => [["whsec_TestSigningSecretOfTheEndpoint\n"], $shape];
        yield 'too long' => [['whsec_'.str_repeat('a', 251)], $shape];
    }

    public function testFourSecretsOfSixteenCharacters(): void
    {
        $this->expectNotToPerformAssertions();

        new WebhookSignature(array_fill(0, 4, 'whsec_1234567890123456'), FakeStripe::clock());
        new WebhookSignature(['whsec_'.str_repeat('a', 250)], FakeStripe::clock());
    }

    #[DataProvider('refusedTolerances')]
    public function testRefusedTolerances(int $tolerance): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The tolerance of a webhook timestamp is 1 to 3600 seconds.');

        new WebhookSignature([FakeStripe::WEBHOOK_SECRET], FakeStripe::clock(), $tolerance);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedTolerances(): iterable
    {
        yield 'zero' => [0];
        yield 'over an hour' => [3601];
    }

    public function testTheBoundsOfTheTolerance(): void
    {
        $this->expectNotToPerformAssertions();

        new WebhookSignature([FakeStripe::WEBHOOK_SECRET], FakeStripe::clock(), 1)->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 1));
        new WebhookSignature([FakeStripe::WEBHOOK_SECRET], FakeStripe::clock(), 3600)->verify(self::PAYLOAD, FakeStripe::sign(self::PAYLOAD, at: FakeStripe::NOW - 3600));
    }

    private function signature(): WebhookSignature
    {
        return new WebhookSignature([FakeStripe::WEBHOOK_SECRET], FakeStripe::clock());
    }
}
