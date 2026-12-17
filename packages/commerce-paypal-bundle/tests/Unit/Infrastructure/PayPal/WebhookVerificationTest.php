<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure\PayPal;

use InvalidArgumentException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalUnreachable;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEvent;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\WebhookVerification;
use Phil\CommercePaypalBundle\Tests\Fixture\FakePayPal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(WebhookVerification::class)]
#[CoversClass(PayPalEvent::class)]
final class WebhookVerificationTest extends TestCase
{
    public function testPayPalIsAskedToVerifyTheEventAsItCameWithItsHeadersAndTheWebhookId(): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();
        // Spaces, an escaped slash and a decimal written with a trailing zero: an encoding again would change them.
        $payload = '{ "id": "'.FakePayPal::EVENT.'", "event_type": "PAYMENT.CAPTURE.COMPLETED", "resource": {"id": "'.FakePayPal::CAPTURE.'", "amount": {"value": 10.50}, "href": "https:\/\/x"} }';

        $event = $paypal->verification()->verify($payload, FakePayPal::headers());

        self::assertSame([FakePayPal::EVENT, 'PAYMENT.CAPTURE.COMPLETED', FakePayPal::CAPTURE], [$event->id, $event->type, $event->resource->string('id')]);
        $request = $paypal->request(1);
        self::assertSame('POST /v1/notifications/verify-webhook-signature', $request['method'].' '.$request['path']);
        $headers = FakePayPal::headers();
        self::assertSame(
            '{"auth_algo":"SHA256withRSA","cert_url":"'.$headers['paypal-cert-url'][0].'","transmission_id":"'.$headers['paypal-transmission-id'][0].'","transmission_sig":"'.$headers['paypal-transmission-sig'][0].'","transmission_time":"2026-11-20T12:00:00Z","webhook_id":"'.FakePayPal::WEBHOOK_ID.'","webhook_event":'.$payload.'}',
            $request['body'],
        );
        self::assertArrayNotHasKey('paypal-request-id', $request['headers']);
    }

    public function testAnEventWithoutAResourceHasAnEmptyOne(): void
    {
        $event = PayPalEvent::fromPayload('{"id":"WH-1","event_type":"A"}');

        self::assertNull($event->resource->string('id'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function verificationStatuses(): iterable
    {
        yield 'a failure' => ['{"verification_status":"FAILURE"}'];
        yield 'a status in lowercase' => ['{"verification_status":"success"}'];
        yield 'no status' => ['{}'];
    }

    #[DataProvider('verificationStatuses')]
    public function testAnEventPayPalDoesNotVerifyIsRefused(string $answer): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/notifications/verify-webhook-signature', $answer);

        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains("PayPal did not verify the webhook's signature.");

        $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), FakePayPal::headers());
    }

    public function testAVerificationPayPalRefusesAsMalformedIsARefusedNotification(): void
    {
        foreach ([400, 404, 422, 499] as $status) {
            $paypal = new FakePayPal();
            $paypal->refuse('POST', '/v1/notifications/verify-webhook-signature', $status, 'VALIDATION_ERROR');

            try {
                $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), FakePayPal::headers());
                self::fail('Refused.');
            } catch (InvalidNotification $invalidNotification) {
                self::assertSame('PayPal refused to verify the webhook.', $invalidNotification->getMessage());
            }
        }
    }

    public function testAVerificationPayPalFailsIsLeftToBeRetried(): void
    {
        foreach ([500, 503] as $status) {
            $paypal = new FakePayPal();
            $paypal->refuse('POST', '/v1/notifications/verify-webhook-signature', $status, 'INTERNAL_SERVER_ERROR');

            try {
                $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), FakePayPal::headers());
                self::fail('Failed.');
            } catch (PayPalRequestFailed $payPalRequestFailed) {
                self::assertSame($status, $payPalRequestFailed->status);
            }
        }
    }

    public function testAVerificationOfAnUnreadableAnswerIsLeftToBeRetried(): void
    {
        $paypal = new FakePayPal();
        $paypal->answer('POST', '/v1/notifications/verify-webhook-signature', 'SUCCESS');

        $this->expectException(PayPalRequestFailed::class);

        $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), FakePayPal::headers());
    }

    public function testAVerificationWithoutPayPalIsLeftToBeRetried(): void
    {
        $paypal = new FakePayPal();
        $paypal->answerWith('POST', '/v1/notifications/verify-webhook-signature', new MockResponse('', ['error' => 'timeout']));

        $this->expectException(PayPalUnreachable::class);

        $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), FakePayPal::headers());
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function badHeaders(): iterable
    {
        yield 'no algorithm' => [WebhookVerification::AUTH_ALGO, []];
        yield 'two algorithms' => [WebhookVerification::AUTH_ALGO, ['SHA256withRSA', 'SHA256withRSA']];
        yield 'an algorithm with a dash' => [WebhookVerification::AUTH_ALGO, ['SHA-256']];
        yield 'an algorithm too long' => [WebhookVerification::AUTH_ALGO, [str_repeat('A', 33)]];
        yield 'an algorithm and a line feed' => [WebhookVerification::AUTH_ALGO, ["SHA256withRSA\n"]];
        yield 'a certificate elsewhere' => [WebhookVerification::CERT_URL, ['https://evil.example/v1/notifications/certs/CERT-1']];
        yield 'a certificate of a lookalike host' => [WebhookVerification::CERT_URL, ['https://api.paypal.com.evil.example/certs/CERT-1']];
        yield 'a certificate over http' => [WebhookVerification::CERT_URL, ['http://api.paypal.com/v1/notifications/certs/CERT-1']];
        yield 'a certificate of PayPal and a line feed' => [WebhookVerification::CERT_URL, ["https://api.paypal.com/v1/notifications/certs/CERT-1\n"]];
        yield 'a certificate of no path' => [WebhookVerification::CERT_URL, ['https://api.paypal.com/']];
        yield 'a certificate before the host' => [WebhookVerification::CERT_URL, ['xhttps://api.paypal.com/c']];
        yield 'a transmission id of a slash' => [WebhookVerification::TRANSMISSION_ID, ['a/b']];
        yield 'a transmission id too long' => [WebhookVerification::TRANSMISSION_ID, [str_repeat('a', 65)]];
        yield 'a transmission id and a line feed' => [WebhookVerification::TRANSMISSION_ID, ["abc\n"]];
        yield 'a signature of a space' => [WebhookVerification::TRANSMISSION_SIG, ['ab cd']];
        yield 'a signature of three paddings' => [WebhookVerification::TRANSMISSION_SIG, ['abcd===']];
        yield 'a signature too long' => [WebhookVerification::TRANSMISSION_SIG, [str_repeat('a', 2049)]];
        yield 'a signature and a line feed' => [WebhookVerification::TRANSMISSION_SIG, ["abcd\n"]];
        yield 'a time without a zone' => [WebhookVerification::TRANSMISSION_TIME, ['2026-11-20T12:00:00']];
        yield 'a time of another zone' => [WebhookVerification::TRANSMISSION_TIME, ['2026-11-20T12:00:00+01:00']];
        yield 'a time and a line feed' => [WebhookVerification::TRANSMISSION_TIME, ["2026-11-20T12:00:00Z\n"]];
        yield 'a time with ten fractional digits' => [WebhookVerification::TRANSMISSION_TIME, ['2026-11-20T12:00:00.1234567890Z']];
        yield 'a time before something' => [WebhookVerification::TRANSMISSION_TIME, ['x2026-11-20T12:00:00Z']];
    }

    /**
     * @param list<string> $values
     */
    #[DataProvider('badHeaders')]
    public function testAHeaderMissingOrMalformedIsRefusedWithoutAskingPayPal(string $header, array $values): void
    {
        $paypal = new FakePayPal();
        $headers = FakePayPal::headers();
        $headers[$header] = $values;

        try {
            $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), $headers);
            self::fail('Refused.');
        } catch (InvalidNotification $invalidNotification) {
            self::assertSame(\sprintf('A PayPal webhook carries one well-formed %s header.', $header), $invalidNotification->getMessage());
        }

        self::assertSame([], $paypal->requests);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function goodHeaders(): iterable
    {
        yield 'a certificate of the live host' => [WebhookVerification::CERT_URL, 'https://api.paypal.com/v1/notifications/certs/CERT-1'];
        yield 'a certificate of the live API host' => [WebhookVerification::CERT_URL, 'https://api-m.paypal.com/v1/notifications/certs/CERT-1'];
        yield 'a certificate of the sandbox API host' => [WebhookVerification::CERT_URL, 'https://api-m.sandbox.paypal.com/v1/notifications/certs/CERT-1'];
        yield 'a time with milliseconds' => [WebhookVerification::TRANSMISSION_TIME, '2026-11-20T12:00:00.123Z'];
        yield 'a time with nine fractional digits' => [WebhookVerification::TRANSMISSION_TIME, '2026-11-20T12:00:00.123456789Z'];
        yield 'a signature of one padding' => [WebhookVerification::TRANSMISSION_SIG, 'abc='];
        yield 'a signature without padding' => [WebhookVerification::TRANSMISSION_SIG, 'ab+/'];
        yield 'a signature of the longest length' => [WebhookVerification::TRANSMISSION_SIG, str_repeat('a', 2048).'=='];
        yield 'a transmission id of the longest length' => [WebhookVerification::TRANSMISSION_ID, str_repeat('a', 64)];
        yield 'an algorithm of the longest length' => [WebhookVerification::AUTH_ALGO, str_repeat('A', 32)];
    }

    #[DataProvider('goodHeaders')]
    public function testHeadersOfPayPalsShapesAreSent(string $header, string $value): void
    {
        $paypal = new FakePayPal();
        $paypal->verifies();

        $headers = FakePayPal::headers();
        $headers[$header] = [$value];

        $paypal->verification()->verify(FakePayPal::event('PAYMENT.CAPTURE.COMPLETED', []), $headers);

        self::assertStringContainsString(json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), $paypal->request(1)['body']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badPayloads(): iterable
    {
        yield 'not JSON' => ['{"id":', 'A PayPal webhook body is JSON.'];
        yield 'too deep' => [str_repeat('[', 32).str_repeat(']', 32), 'A PayPal webhook body is JSON.'];
        yield 'a list' => ['[1]', 'A PayPal webhook event has an id and a type.'];
        yield 'a string' => ['"event"', 'A PayPal webhook event has an id and a type.'];
        yield 'no id' => ['{"event_type":"PAYMENT.CAPTURE.COMPLETED"}', 'A PayPal webhook event has an id and a type.'];
        yield 'an id of a slash' => ['{"id":"a/b","event_type":"PAYMENT.CAPTURE.COMPLETED"}', 'A PayPal webhook event has an id and a type.'];
        yield 'no type' => ['{"id":"WH-1"}', 'A PayPal webhook event has an id and a type.'];
        yield 'a type in lowercase' => ['{"id":"WH-1","event_type":"payment.capture.completed"}', 'A PayPal webhook event has an id and a type.'];
        yield 'a type too long' => ['{"id":"WH-1","event_type":"A'.str_repeat('B', 128).'"}', 'A PayPal webhook event has an id and a type.'];
        yield 'a type and a line feed' => ['{"id":"WH-1","event_type":"A\n"}', 'A PayPal webhook event has an id and a type.'];
        yield 'a type of a space' => ['{"id":"WH-1","event_type":"A B"}', 'A PayPal webhook event has an id and a type.'];
    }

    #[DataProvider('badPayloads')]
    public function testABodyThatIsNoEventIsRefusedWithoutAskingPayPal(string $payload, string $message): void
    {
        $paypal = new FakePayPal();

        try {
            $paypal->verification()->verify($payload, FakePayPal::headers());
            self::fail('Refused.');
        } catch (InvalidNotification $invalidNotification) {
            self::assertSame($message, $invalidNotification->getMessage());
        }

        self::assertSame([], $paypal->requests);
    }

    public function testATypeOfTheLongestLengthIsRead(): void
    {
        $type = 'A'.str_repeat('B.-_9', 25).'CC';

        self::assertSame($type, PayPalEvent::fromPayload('{"id":"WH-1","event_type":"'.$type.'"}')->type);
    }

    public function testADepthOf32IsRead(): void
    {
        $resource = str_repeat('{"a":', 30).'1'.str_repeat('}', 30);

        self::assertSame('WH-1', PayPalEvent::fromPayload('{"id":"WH-1","event_type":"A","resource":'.$resource.'}')->id);
    }

    public function testTheWebhookIdIsAPayPalId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A PayPal webhook id is 1 to 64 letters, digits or "-".');

        new WebhookVerification(new FakePayPal()->api(), '"injected"');
    }
}
