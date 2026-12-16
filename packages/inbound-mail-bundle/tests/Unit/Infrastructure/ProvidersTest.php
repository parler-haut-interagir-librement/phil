<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure;

use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use OpenSSLCertificateSigningRequest;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\InboundMailBundle\Infrastructure\Webhook\InboundMailConsumer;
use Phil\InboundMailBundle\Infrastructure\Webhook\KeptEvent;
use Phil\InboundMailBundle\Infrastructure\Webhook\MailgunRequestParser;
use Phil\InboundMailBundle\Infrastructure\Webhook\PostmarkRequestParser;
use Phil\InboundMailBundle\Infrastructure\Webhook\SesRequestParser;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Handlers;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Mail;
use Phil\InboundMailBundle\Tests\Unit\Fixture\RecordingHandler;
use Phil\MimeReader\MimeReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

#[CoversClass(PostmarkRequestParser::class)]
#[CoversClass(MailgunRequestParser::class)]
#[CoversClass(SesRequestParser::class)]
#[CoversClass(KeptEvent::class)]
final class ProvidersTest extends TestCase
{
    private const string POSTMARK = 'inbound:a password of thirty bytes!!';

    private const string MAILGUN = 'key-0123456789abcdef';

    private const string TOPIC = 'arn:aws:sns:us-east-1:123456789012:inbound';

    private const string CERTIFICATE_URL = 'https://sns.us-east-1.amazonaws.com/SimpleNotificationService-0123.pem';

    private InMemoryRawMessageStore $store;

    private RecordingHandler $handler;

    private MockClock $clock;

    private static ?OpenSSLAsymmetricKey $key = null;

    private static string $certificate = '';

    /**
     * @var list<string> the URLs the SES parser fetched
     */
    private array $fetched = [];

    /**
     * @var list<array{mixed, mixed}> the timeout and the redirects each fetch allowed
     */
    private array $fetchOptions = [];

    protected function setUp(): void
    {
        $this->store = new InMemoryRawMessageStore();
        $this->handler = new RecordingHandler();
        $this->clock = new MockClock('2026-12-04 10:00:00', 'UTC');
    }

    public function testPostmarkKeepsTheRawEmail(): void
    {
        $raw = Mail::raw();
        $event = $this->postmark()->parse($this->postmarkRequest(['RawEmail' => $raw, 'OriginalRecipient' => 'Support@Example.com', 'TextBody' => 'Hello']), self::POSTMARK);
        $key = RawMessage::keyOf('m1@example.org', ['support@example.com'], $raw);

        self::assertEquals(new RemoteEvent(KeptEvent::RECEIVED, $key, ['key' => $key]), $event);
        self::assertSame(['support@example.com'], $this->store->get($key)?->recipients);

        new InboundMailConsumer($this->receiver())->consume(new RemoteEvent(KeptEvent::RECEIVED, $key, []));
        self::assertCount(1, $this->handler->deliveries);
        self::assertEquals(new RemoteEvent(KeptEvent::DUPLICATE, $key, ['key' => $key]), $this->postmark()->parse($this->postmarkRequest(['RawEmail' => $raw, 'OriginalRecipient' => 'support@example.com']), self::POSTMARK));

        $event = $this->postmark()->parse($this->postmarkRequest(['RawEmail' => Mail::raw(['Message-ID' => '<m2@x>']), 'OriginalRecipient' => 'not an address']), self::POSTMARK);
        self::assertInstanceOf(RemoteEvent::class, $event);
        self::assertSame([], $this->store->get($event->getId())?->recipients, 'a recipient that is not an address is left to the addressees');
    }

    public function testWhatPostmarkRefuses(): void
    {
        $this->assertRefused($this->postmark(), 500, 'The secret of the Postmark webhook is its Basic credentials, "user:password", at least 32 bytes.', $this->postmarkRequest([]), 'short:secret');
        $this->assertRefused($this->postmark(), 401, 'The credentials are wrong.', $this->postmarkRequest(['RawEmail' => 'x'], 'inbound:wrong'), self::POSTMARK);
        $this->assertRefused($this->postmark(), 401, 'The credentials are wrong.', Request::create('/', 'POST', content: '{}'), self::POSTMARK);
        $this->assertRefused($this->postmark(), 400, 'The body is not JSON.', $this->postmarkRequest(null, content: '{'), self::POSTMARK);
        $this->assertRefused($this->postmark(), 413, 'The webhook is too large.', $this->postmarkRequest(null, content: str_repeat(' ', 4096 * PostmarkRequestParser::JSON_OVERHEAD + 1)), self::POSTMARK);
        $this->assertRefused($this->postmark(), 422, 'The webhook carries no RawEmail: turn on "Include raw email content" for the server.', $this->postmarkRequest(['TextBody' => 'Hello']), self::POSTMARK);
        $this->assertRefused($this->postmark(), 422, 'The webhook carries no RawEmail: turn on "Include raw email content" for the server.', $this->postmarkRequest(['RawEmail' => '']), self::POSTMARK);
        $this->assertRefused($this->postmark(), 422, 'The webhook carries no RawEmail: turn on "Include raw email content" for the server.', $this->postmarkRequest(null, content: '"text"'), self::POSTMARK);
        $this->assertRefused($this->postmark(), 400, 'A message is kept up to 4096 bytes.', $this->postmarkRequest(['RawEmail' => str_repeat('a', 4097)]), self::POSTMARK);
        $this->assertRefused($this->postmark(), 406, 'Request does not match.', Request::create('/', 'GET'), self::POSTMARK);

        $request = $this->postmarkRequest(['RawEmail' => Mail::raw()]);
        self::assertInstanceOf(RemoteEvent::class, $this->postmark()->parse($request, self::POSTMARK), 'a body of exactly the limit is read');

        $this->assertRefused($this->postmark(), 400, 'The body is not JSON.', $this->postmarkRequest(['RawEmail' => Mail::raw(), 'Headers' => $this->nested(31)]), self::POSTMARK);
        self::assertInstanceOf(RemoteEvent::class, $this->postmark()->parse($this->postmarkRequest(['RawEmail' => Mail::raw(['Message-ID' => '<n@x>']), 'Headers' => $this->nested(30)]), self::POSTMARK), 'JSON nested 32 deep');

        $credentials = 'inbound:'.str_repeat('p', PostmarkRequestParser::MIN_SECRET_BYTES - 8);
        self::assertInstanceOf(RemoteEvent::class, $this->postmark()->parse($this->postmarkRequest(['RawEmail' => Mail::raw(['Message-ID' => '<s@x>'])], $credentials), $credentials), 'credentials of the shortest length');
    }

    public function testMailgunKeepsTheBodyMime(): void
    {
        $raw = Mail::raw();
        $event = $this->mailgun()->parse($this->mailgunRequest(['body-mime' => $raw, 'recipient' => 'support@example.com, ,Sales@Example.com']), self::MAILGUN);
        $key = RawMessage::keyOf('m1@example.org', ['support@example.com', 'sales@example.com'], $raw);

        self::assertEquals(new RemoteEvent(KeptEvent::RECEIVED, $key, ['key' => $key]), $event);
        self::assertSame(['support@example.com', 'sales@example.com'], $this->store->get($key)?->recipients);

        $event = $this->mailgun()->parse($this->mailgunRequest(['body-mime' => Mail::raw(['Message-ID' => '<m2@x>'])]), self::MAILGUN);
        self::assertInstanceOf(RemoteEvent::class, $event);
        self::assertSame([], $this->store->get($event->getId())?->recipients);

        foreach ([-300, 300] as $skew) {
            self::assertInstanceOf(RemoteEvent::class, $this->mailgun()->parse($this->mailgunRequest(['body-mime' => Mail::raw()], $this->clock->now()->getTimestamp() + $skew), self::MAILGUN), 'the tolerance is inclusive');
        }
    }

    public function testWhatMailgunRefuses(): void
    {
        $now = $this->clock->now()->getTimestamp();
        $this->assertRefused($this->mailgun(), 500, 'The secret of the Mailgun webhook is its signing key, at least 16 bytes.', $this->mailgunRequest([]), 'short');
        $this->assertRefused($this->mailgun(), 401, 'The signature is missing or malformed.', Request::create('/', 'POST', ['timestamp' => (string) $now, 'token' => 't']), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 401, 'The signature is missing or malformed.', Request::create('/', 'POST', ['timestamp' => 'x'.$now, 'token' => 't', 'signature' => str_repeat('a', 64)]), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 401, 'The signature is missing or malformed.', Request::create('/', 'POST', ['timestamp' => (string) $now, 'token' => 't', 'signature' => str_repeat('a', 64).'0']), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 401, 'The signature is too old or from the future.', $this->mailgunRequest(['body-mime' => 'x'], $now - 301), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 401, 'The signature is too old or from the future.', $this->mailgunRequest(['body-mime' => 'x'], $now + 301), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 401, 'The signature is wrong.', $this->mailgunRequest(['body-mime' => 'x'], secret: 'key-another-key-of-ours'), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 422, 'The post carries no body-mime: forward to a URL that ends in "mime".', $this->mailgunRequest(['body-plain' => 'Hello']), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 413, 'A message is received up to 4096 bytes.', $this->mailgunRequest(['body-mime' => str_repeat('a', 4097)]), self::MAILGUN);
        $this->assertRefused($this->mailgun(), 400, 'An envelope recipient is an email address.', $this->mailgunRequest(['body-mime' => Mail::raw(), 'recipient' => 'nobody']), self::MAILGUN);

        self::assertInstanceOf(RemoteEvent::class, $this->mailgun()->parse($this->mailgunRequest(['body-mime' => str_repeat('a', 4096)]), self::MAILGUN), 'a message of exactly the limit');
        self::assertInstanceOf(RemoteEvent::class, $this->mailgun()->parse($this->mailgunRequest(['body-mime' => Mail::raw(['Message-ID' => '<m3@x>'])], secret: str_repeat('k', 16)), str_repeat('k', 16)), 'a key of the shortest length');
    }

    public function testSesConfirmsTheSubscriptionOfAnAllowedTopic(): void
    {
        $subscribe = 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription&TopicArn='.self::TOPIC.'&Token=abc';
        $event = $this->ses()->parse($this->signed([
            'Type' => 'SubscriptionConfirmation',
            'MessageId' => 'm-1',
            'Token' => 'abc',
            'TopicArn' => self::TOPIC,
            'Message' => 'You have chosen to subscribe.',
            'SubscribeURL' => $subscribe,
            'Timestamp' => '2026-12-04T10:00:00.000Z',
        ]), 'arn:aws:sns:us-east-1:123456789012:other, '.self::TOPIC);

        self::assertEquals(new RemoteEvent(SesRequestParser::SUBSCRIPTION_CONFIRMED, 'm-1', []), $event);
        self::assertSame([self::CERTIFICATE_URL, $subscribe], $this->fetched);
        self::assertSame([[10.0, 0], [10.0, 0]], $this->fetchOptions, 'ten seconds at most, no redirect');

        self::assertInstanceOf(RemoteEvent::class, $event);
        new InboundMailConsumer($this->receiver())->consume($event);
        self::assertSame([], $this->handler->deliveries, 'nothing to process');
    }

    public function testSesKeepsTheContentOfANotification(): void
    {
        $raw = Mail::raw();
        $parser = $this->ses();
        $event = $parser->parse($this->notification(['notificationType' => 'Received', 'receipt' => ['recipients' => ['support@example.com', 42]], 'content' => $raw]), self::TOPIC);
        $key = RawMessage::keyOf('m1@example.org', ['support@example.com'], $raw);

        self::assertEquals(new RemoteEvent(KeptEvent::RECEIVED, $key, ['key' => $key]), $event);
        self::assertSame($raw, $this->store->get($key)?->raw);

        $second = Mail::raw(['Message-ID' => '<m2@x>']);
        $event = $parser->parse($this->notification(['notificationType' => 'Received', 'content' => base64_encode($second)], subject: 'Amazon SES Email Receipt Notification', version: '1'), self::TOPIC);
        self::assertInstanceOf(RemoteEvent::class, $event);
        self::assertSame($second, $this->stored($event->getId())->raw, 'content in base64');
        self::assertSame([], $this->stored($event->getId())->recipients);
        self::assertSame([self::CERTIFICATE_URL], $this->fetched, 'the certificate is fetched once');

        $many = array_map(static fn (int $n): string => 'r'.$n.'@example.com', range(1, 120));
        $event = $parser->parse($this->notification(['notificationType' => 'Received', 'receipt' => ['recipients' => $many], 'content' => Mail::raw(['Message-ID' => '<m3@x>'])]), self::TOPIC);
        self::assertInstanceOf(RemoteEvent::class, $event);
        self::assertCount(RawMessage::MAX_RECIPIENTS, $this->stored($event->getId())->recipients);
    }

    public function testSesPassesOverWhatIsNotAReceivedMessage(): void
    {
        $parser = $this->ses();
        $event = $parser->parse($this->notification(['notificationType' => 'Bounce']), self::TOPIC);
        self::assertInstanceOf(RemoteEvent::class, $event);
        self::assertSame(SesRequestParser::PASSED_OVER, $event->getName());

        $event = $parser->parse($this->signed(['Type' => 'UnsubscribeConfirmation', 'MessageId' => 'm-2', 'Token' => 't', 'TopicArn' => self::TOPIC, 'Message' => 'Bye', 'SubscribeURL' => 'https://sns.us-east-1.amazonaws.com/?x', 'Timestamp' => 't']), self::TOPIC);
        self::assertEquals(new RemoteEvent(SesRequestParser::PASSED_OVER, 'm-2', []), $event);
        self::assertSame([self::CERTIFICATE_URL], $this->fetched, 'an unsubscription is not answered');
    }

    public function testWhatSesRefuses(): void
    {
        $received = ['notificationType' => 'Received', 'content' => Mail::raw()];

        $this->assertRefused($this->ses(), 500, 'The secret of the SES webhook lists the ARNs of the SNS topics it takes, separated by commas.', $this->notification($received), ' , topic');
        $this->assertRefused($this->ses(), 400, 'The body is not JSON.', $this->sesRequest(null, content: '{'), self::TOPIC);
        $this->assertRefused($this->ses(), 413, 'An SNS message is smaller.', $this->sesRequest(null, content: str_repeat(' ', SesRequestParser::MAX_BODY_BYTES + 1)), self::TOPIC);
        $this->assertRefused($this->ses(), 400, 'The body is not an SNS message.', $this->sesRequest(null, content: '"text"'), self::TOPIC);
        $this->assertRefused($this->ses(), 400, 'The body is not an SNS message.', $this->sesRequest(['Type' => 'Other']), self::TOPIC);
        $this->assertRefused($this->ses(), 400, 'The SNS message has no MessageId.', $this->sesRequest(['Type' => 'Notification', 'Message' => 'm', 'MessageId' => 42]), self::TOPIC);
        $this->assertRefused($this->ses(), 400, 'The SNS message has no Signature.', $this->notification($received, unset: 'Signature'), self::TOPIC);
        $this->assertRefused($this->ses(), 403, 'The topic is not one the webhook takes.', $this->notification($received), 'arn:aws:sns:us-east-1:123456789012:other');
        $this->assertRefused($this->ses(), 401, 'The signature version is not 1 or 2.', $this->notification($received, version: '3'), self::TOPIC);
        $this->assertRefused($this->ses(), 401, 'The signature is wrong.', $this->notification($received, tamper: true), self::TOPIC);
        $this->assertRefused($this->ses(), 401, 'The signature is wrong.', $this->notification($received, signature: '!not base64'), self::TOPIC);
        $this->assertRefused($this->ses(), 401, 'The signature is wrong.', $this->notification($received, version: '1', signVersion: '2'), self::TOPIC);
        $this->assertRefused($this->ses(), 401, 'The signing certificate is not one of Amazon SNS.', $this->notification($received, certificateUrl: 'https://sns.us-east-1.amazonaws.com.evil.example/x.pem'), self::TOPIC);
        $this->assertRefused($this->ses(), 401, 'The signing certificate is not one of Amazon SNS.', $this->notification($received, certificateUrl: 'http://sns.us-east-1.amazonaws.com/x.pem'), self::TOPIC);
        $this->assertRefused($this->ses(), 401, 'The signing certificate is not one of Amazon SNS.', $this->notification($received, certificateUrl: 'https://sns.us-east-1.amazonaws.com/x.pem?x=1'), self::TOPIC);
        $this->assertRefused($this->ses('not a certificate'), 401, 'The signing certificate cannot be read.', $this->notification($received), self::TOPIC);
        $this->assertRefused($this->ses(str_pad(self::$certificate, SesRequestParser::MAX_CERTIFICATE_BYTES + 1, "\n")), 401, 'The signing certificate cannot be read.', $this->notification($received), self::TOPIC);
        $this->assertRefused($this->ses(status: 500), 502, 'Amazon SNS could not be reached.', $this->notification($received), self::TOPIC);
        $this->assertRefused($this->ses(), 400, 'The notification is not JSON.', $this->signed(['Type' => 'Notification', 'MessageId' => 'm', 'TopicArn' => self::TOPIC, 'Message' => '{', 'Timestamp' => 't']), self::TOPIC);
        $this->assertRefused($this->ses(), 422, 'The notification carries no content: a message over 150 KB is stored in S3, which is not read.', $this->notification(['notificationType' => 'Received']), self::TOPIC);
        $this->assertRefused($this->ses(), 400, 'The subscription is not to confirm with Amazon SNS.', $this->signed(['Type' => 'SubscriptionConfirmation', 'MessageId' => 'm', 'Token' => 't', 'TopicArn' => self::TOPIC, 'Message' => 'm', 'SubscribeURL' => 'https://evil.example/?Action=x', 'Timestamp' => 't']), self::TOPIC);

        self::assertInstanceOf(RemoteEvent::class, $this->ses(str_pad(self::$certificate, SesRequestParser::MAX_CERTIFICATE_BYTES, "\n"))->parse($this->notification($received), self::TOPIC), 'a certificate of the largest size');
        self::assertInstanceOf(RemoteEvent::class, $this->ses()->parse($this->notification($received, certificateUrl: 'https://sns.cn-north-1.amazonaws.com.cn/a/b-c_d.pem'), self::TOPIC), 'a region in China');

        $this->assertRefused($this->ses(), 400, 'The body is not JSON.', $this->withField($this->notification($received), $this->nested(7)), self::TOPIC);
        self::assertInstanceOf(RemoteEvent::class, $this->ses()->parse($this->withField($this->notification($received), $this->nested(6)), self::TOPIC), 'an SNS message nested 8 deep');
        $this->assertRefused($this->ses(), 400, 'The notification is not JSON.', $this->notification($received + ['mail' => $this->nested(15)]), self::TOPIC);
        self::assertInstanceOf(RemoteEvent::class, $this->ses()->parse($this->notification($received + ['mail' => $this->nested(14)]), self::TOPIC), 'a notification nested 16 deep');
    }

    /**
     * Arrays nested as deep as asked, the outermost counted.
     *
     * @return list<mixed>
     */
    private function nested(int $levels): array
    {
        $nested = [];

        for ($level = 1; $level < $levels; ++$level) {
            $nested = [$nested];
        }

        return $nested;
    }

    private function assertRefused(AbstractRequestParser $parser, int $status, string $message, Request $request, string $secret): void
    {
        try {
            $parser->parse($request, $secret);
            self::fail('The request is refused: '.$message);
        } catch (RejectWebhookException $rejectWebhookException) {
            self::assertSame([$status, $message], [$rejectWebhookException->getStatusCode(), $rejectWebhookException->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function postmarkRequest(?array $payload, string $credentials = self::POSTMARK, ?string $content = null): Request
    {
        [$user, $password] = explode(':', $credentials, 2);

        return Request::create('/webhook/phil_inbound_mail_postmark', 'POST', server: ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $password, 'CONTENT_TYPE' => 'application/json'], content: $content ?? json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, string> $fields
     */
    private function mailgunRequest(array $fields, ?int $timestamp = null, string $secret = self::MAILGUN): Request
    {
        $timestamp = (string) ($timestamp ?? $this->clock->now()->getTimestamp());
        $token = bin2hex(random_bytes(25));

        return Request::create('/webhook/phil_inbound_mail_mailgun_mime', 'POST', $fields + ['timestamp' => $timestamp, 'token' => $token, 'signature' => hash_hmac('sha256', $timestamp.$token, $secret)]); // @phpstan-ignore phil.hmacSecretKey (Mailgun's own signature)
    }

    /**
     * @param array<string, mixed>|null $message
     */
    private function sesRequest(?array $message, ?string $content = null): Request
    {
        return Request::create('/webhook/phil_inbound_mail_ses', 'POST', server: ['CONTENT_TYPE' => 'text/plain; charset=UTF-8'], content: $content ?? json_encode($message, \JSON_THROW_ON_ERROR));
    }

    /**
     * An SNS notification of SES, signed by the test certificate.
     *
     * @param array<string, mixed> $notification
     */
    private function notification(array $notification, ?string $subject = null, string $version = '2', ?string $signVersion = null, bool $tamper = false, ?string $signature = null, string $certificateUrl = self::CERTIFICATE_URL, ?string $unset = null): Request
    {
        $message = ['Type' => 'Notification', 'MessageId' => 'n-'.bin2hex(random_bytes(4)), 'TopicArn' => self::TOPIC, 'Message' => json_encode($notification, \JSON_THROW_ON_ERROR), 'Timestamp' => '2026-12-04T10:00:00.000Z'];

        if (null !== $subject) {
            $message['Subject'] = $subject;
        }

        return $this->signed($message, $version, $signVersion, $tamper, $signature, $certificateUrl, $unset);
    }

    /**
     * An SNS message signed as its type signs, by the test certificate.
     *
     * @param array<string, string> $message
     */
    private function signed(array $message, string $version = '2', ?string $signVersion = null, bool $tamper = false, ?string $signature = null, string $certificateUrl = self::CERTIFICATE_URL, ?string $unset = null): Request
    {
        $fields = 'Notification' === $message['Type'] ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'] : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        $signed = '';

        foreach ($fields as $field) {
            if (isset($message[$field])) {
                $signed .= $field."\n".$message[$field]."\n";
            }
        }

        openssl_sign($signed, $signature64, $this->key(), '1' === ($signVersion ?? $version) ? \OPENSSL_ALGO_SHA1 : \OPENSSL_ALGO_SHA256);
        self::assertIsString($signature64);
        $message += ['SignatureVersion' => $version, 'Signature' => $signature ?? base64_encode($signature64), 'SigningCertURL' => $certificateUrl];

        if ($tamper) {
            $message['MessageId'] .= 'x';
        }

        if (null !== $unset) {
            unset($message[$unset]);
        }

        return $this->sesRequest($message);
    }

    /**
     * The SNS message of a request with a field it does not sign.
     *
     * @param list<mixed> $value
     */
    private function withField(Request $request, array $value): Request
    {
        $message = json_decode($request->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($message);

        return $this->sesRequest(['Extra' => $value] + $message);
    }

    private function key(): OpenSSLAsymmetricKey
    {
        if (self::$key instanceof OpenSSLAsymmetricKey) {
            return self::$key;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $signer = $key;
        $request = openssl_csr_new(['commonName' => 'sns.amazonaws.com'], $signer);
        self::assertInstanceOf(OpenSSLCertificateSigningRequest::class, $request);
        $certificate = openssl_csr_sign($request, null, $key, 1);
        self::assertInstanceOf(OpenSSLCertificate::class, $certificate);
        openssl_x509_export($certificate, $pem);
        self::assertIsString($pem);
        self::$certificate = $pem;

        return self::$key = $key;
    }

    private function stored(string $key): RawMessage
    {
        $message = $this->store->get($key);
        self::assertInstanceOf(RawMessage::class, $message);

        return $message;
    }

    private function ses(?string $certificate = null, int $status = 200): SesRequestParser
    {
        $this->key();
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($certificate, $status): MockResponse {
            $this->fetched[] = $url;
            $this->fetchOptions[] = [$options['timeout'] ?? null, $options['max_redirects'] ?? null];

            return new MockResponse(str_ends_with($url, '.pem') ? ($certificate ?? self::$certificate) : '<ConfirmSubscriptionResponse/>', ['http_code' => $status]);
        });

        return new SesRequestParser($this->receiver(), $http);
    }

    private function postmark(): PostmarkRequestParser
    {
        return new PostmarkRequestParser($this->receiver(), 4096);
    }

    private function mailgun(): MailgunRequestParser
    {
        return new MailgunRequestParser($this->receiver(), $this->clock, 4096);
    }

    private function receiver(): InboundMailReceiver
    {
        return new InboundMailReceiver(
            new MimeReader(),
            $this->store,
            new Router([new Route('support', 'support@example.com', 'h')]),
            new ScreeningPolicy(['mx.example.com']),
            new Handlers(['h' => $this->handler]),
            $this->clock,
            4096,
        );
    }
}
