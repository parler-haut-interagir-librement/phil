<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Webhook;

use JsonException;
use Override;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use SensitiveParameter;
use SodiumException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Receives the messages Amazon SES hands to an SNS topic, by a receipt rule whose SNS action carries the content, the
 * topic subscribed to the webhook's URL over HTTPS.
 *
 * Every SNS message is checked before it is read: its signature (versions 1 and 2) under the certificate of its
 * `SigningCertURL`, fetched only from an `sns.<region>.amazonaws.com` host over HTTPS, and its topic, one of those the
 * secret lists, separated by commas — anyone can subscribe a URL to a topic of their own. The subscription of an
 * allowed topic is confirmed by fetching its `SubscribeURL`, on the same hosts. SES puts the content in the
 * notification up to 150 KB; a larger message is stored in S3, which this parser does not read, and is refused.
 */
final class SesRequestParser extends AbstractRequestParser
{
    public const string SUBSCRIPTION_CONFIRMED = 'subscription_confirmed';

    public const string PASSED_OVER = 'passed_over';

    /**
     * An SNS message is 256 KiB at most; its JSON envelope and escapes are allowed for.
     */
    public const int MAX_BODY_BYTES = 1_048_576;

    public const int MAX_CERTIFICATE_BYTES = 16_384;

    private const string AMAZON_HOST = 'https://sns\.[a-z0-9-]{1,32}\.amazonaws\.com(?:\.cn)?/';

    /**
     * The fields each type of message signs, in this order; `Subject` only when it is there.
     */
    private const array SIGNED = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /**
     * @var array<string, string> the certificates fetched, by URL, for the life of the worker
     */
    private array $certificates = [];

    public function __construct(
        private readonly InboundMailReceiver $receiver,
        private readonly HttpClientInterface $http,
    ) {
    }

    #[Override]
    protected function getRequestMatcher(): RequestMatcherInterface
    {
        return new MethodRequestMatcher('POST');
    }

    #[Override]
    protected function doParse(Request $request, #[SensitiveParameter] string $secret): RemoteEvent
    {
        $topics = array_filter(array_map(trim(...), explode(',', $secret)), static fn (string $topic): bool => str_starts_with($topic, 'arn:'));

        if ([] === $topics) {
            throw new RejectWebhookException(500, 'The secret of the SES webhook lists the ARNs of the SNS topics it takes, separated by commas.');
        }

        $message = $this->message($request);
        $type = $message['Type'];

        if (!\in_array($message['TopicArn'], $topics, true)) {
            throw new RejectWebhookException(403, 'The topic is not one the webhook takes.');
        }

        $this->verify($message);

        return match ($type) {
            'SubscriptionConfirmation' => $this->confirm($message),
            'Notification' => $this->notification($message['Message']),
            default => new RemoteEvent(self::PASSED_OVER, $message['MessageId'], []),
        };
    }

    /**
     * @return array<string, string> the string fields of the SNS message, those its type signs all there
     */
    private function message(Request $request): array
    {
        try {
            $decoded = json_decode(RequestBody::read($request, self::MAX_BODY_BYTES), true, 8, \JSON_THROW_ON_ERROR);
        } catch (RequestBodyTooLarge $requestBodyTooLarge) {
            throw new RejectWebhookException(413, 'An SNS message is smaller.', $requestBodyTooLarge);
        } catch (JsonException $jsonException) {
            throw new RejectWebhookException(400, 'The body is not JSON.', $jsonException);
        }

        $message = \is_array($decoded) ? array_filter($decoded, is_string(...)) : [];
        $signed = self::SIGNED[$message['Type'] ?? ''] ?? null;

        if (null === $signed) {
            throw new RejectWebhookException(400, 'The body is not an SNS message.');
        }

        foreach ([...array_diff($signed, ['Subject']), 'Signature', 'SignatureVersion', 'SigningCertURL'] as $field) {
            if (!isset($message[$field])) {
                throw new RejectWebhookException(400, \sprintf('The SNS message has no %s.', $field));
            }
        }

        /** @var array<string, string> $message */
        return $message;
    }

    /**
     * @param array<string, string> $message
     */
    private function verify(array $message): void
    {
        $algorithm = match ($message['SignatureVersion']) {
            '1' => \OPENSSL_ALGO_SHA1,
            '2' => \OPENSSL_ALGO_SHA256,
            default => throw new RejectWebhookException(401, 'The signature version is not 1 or 2.'),
        };

        $signed = '';

        foreach (self::SIGNED[$message['Type']] as $field) {
            if (isset($message[$field])) {
                $signed .= $field."\n".$message[$field]."\n";
            }
        }

        $signature = $this->base64($message['Signature']);

        if (null === $signature || 1 !== openssl_verify($signed, $signature, $this->certificate($message['SigningCertURL']), $algorithm)) {
            throw new RejectWebhookException(401, 'The signature is wrong.');
        }
    }

    private function certificate(string $url): string
    {
        if (1 !== preg_match('~^'.self::AMAZON_HOST.'[A-Za-z0-9._/-]{1,256}\.pem\z~', $url)) {
            throw new RejectWebhookException(401, 'The signing certificate is not one of Amazon SNS.');
        }

        if (!isset($this->certificates[$url])) {
            $certificate = $this->fetch($url);

            if (\strlen($certificate) > self::MAX_CERTIFICATE_BYTES || false === openssl_pkey_get_public($certificate)) {
                throw new RejectWebhookException(401, 'The signing certificate cannot be read.');
            }

            $this->certificates[$url] = $certificate;
        }

        return $this->certificates[$url];
    }

    /**
     * @param array<string, string> $message
     */
    private function confirm(array $message): RemoteEvent
    {
        if (1 !== preg_match('~^'.self::AMAZON_HOST.'\?~', $message['SubscribeURL'])) {
            throw new RejectWebhookException(400, 'The subscription is not to confirm with Amazon SNS.');
        }

        $this->fetch($message['SubscribeURL']);

        return new RemoteEvent(self::SUBSCRIPTION_CONFIRMED, $message['MessageId'], []);
    }

    private function notification(string $json): RemoteEvent
    {
        try {
            $notification = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new RejectWebhookException(400, 'The notification is not JSON.', $jsonException);
        }

        if (!\is_array($notification) || 'Received' !== ($notification['notificationType'] ?? null)) {
            return new RemoteEvent(self::PASSED_OVER, hash('sha256', $json), []);
        }

        $content = $notification['content'] ?? null;

        if (!\is_string($content) || '' === $content) {
            throw new RejectWebhookException(422, 'The notification carries no content: a message over 150 KB is stored in S3, which is not read.');
        }

        // The SNS action writes the content in UTF-8 or in base64, as the rule says; a message in clear always holds a
        // colon, which base64 never does.
        $raw = $this->base64($content);
        $receipt = \is_array($notification['receipt'] ?? null) ? $notification['receipt'] : [];
        $recipients = \is_array($receipt['recipients'] ?? null) ? array_values(array_filter($receipt['recipients'], is_string(...))) : [];

        return KeptEvent::of($this->receiver, $raw ?? $content, \array_slice($recipients, 0, RawMessage::MAX_RECIPIENTS));
    }

    private function base64(string $encoded): ?string
    {
        try {
            return sodium_base642bin($encoded, \SODIUM_BASE64_VARIANT_ORIGINAL, "\r\n");
        } catch (SodiumException) {
            return null;
        }
    }

    private function fetch(string $url): string
    {
        try {
            return $this->http->request('GET', $url, ['timeout' => 10, 'max_redirects' => 0])->getContent();
        } catch (HttpClientException $httpClientException) {
            throw new RejectWebhookException(502, 'Amazon SNS could not be reached.', $httpClientException);
        }
    }
}
