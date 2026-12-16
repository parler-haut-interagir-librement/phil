<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Webhook;

use Override;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\RequestBody;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Receives raw messages a mail relay posts to the Webhook component's route: the message as the body, of type
 * `message/rfc822`, its envelope recipients in `Phil-Inbound-Recipients`, separated by commas, and a signature in
 * `Phil-Inbound-Signature: t=<unix time>,v1=<hex>`, the HMAC-SHA256 of the time, the recipients and the body, each
 * followed by a line feed but the last, under a key derived from the webhook's secret by HKDF-SHA256 (`KEY_LABEL`).
 *
 * The message is kept before the answer and processed by the consumer: the remote event carries its key alone, so that
 * a message bus never holds an address or a line of the message. A message already processed answers 202 too, as the
 * event `duplicate`, which the consumer ignores.
 */
final class RawMimeRequestParser extends AbstractRequestParser
{
    public const string SIGNATURE_HEADER = 'Phil-Inbound-Signature';

    public const string RECIPIENTS_HEADER = 'Phil-Inbound-Recipients';

    public const string RECEIVED = KeptEvent::RECEIVED;

    public const string DUPLICATE = KeptEvent::DUPLICATE;

    public const int MIN_SECRET_BYTES = 32;

    /**
     * The label under which the key of the signatures is derived from the webhook's secret, by HKDF-SHA256 to 32 bytes.
     */
    public const string KEY_LABEL = 'phil_inbound_mail.webhook';

    public function __construct(
        private readonly InboundMailReceiver $receiver,
        private readonly ClockInterface $clock,
        private readonly int $maxBytes,
        private readonly int $tolerance = 300,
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
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw new RejectWebhookException(500, \sprintf('The secret of the inbound mail webhook is at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        if ('message/rfc822' !== strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]))) {
            throw new RejectWebhookException(415, 'The body is a message/rfc822.');
        }

        try {
            $raw = RequestBody::read($request, min($this->maxBytes, Limits::MAX_BYTES));
        } catch (RequestBodyTooLarge $requestBodyTooLarge) {
            throw new RejectWebhookException(413, \sprintf('A message is received up to %d bytes.', $this->maxBytes), $requestBodyTooLarge);
        }

        $recipients = $request->headers->get(self::RECIPIENTS_HEADER) ?? '';
        $this->verify($request->headers->get(self::SIGNATURE_HEADER) ?? '', $recipients, $raw, $secret);
        $list = '' === trim($recipients) ? [] : explode(',', $recipients);

        return KeptEvent::of($this->receiver, $raw, $list);
    }

    private function verify(string $header, string $recipients, string $raw, #[SensitiveParameter] string $secret): void
    {
        if (1 !== preg_match('/^t=([0-9]{1,12}),v1=([0-9a-f]{64})\z/', trim($header), $match)) {
            throw new RejectWebhookException(401, 'The signature is missing or malformed.');
        }

        if (abs($this->clock->now()->getTimestamp() - $match[1]) > $this->tolerance) {
            throw new RejectWebhookException(401, 'The signature is too old or from the future.');
        }

        if (!hash_equals(hash_hmac('sha256', $match[1]."\n".$recipients."\n".$raw, hash_hkdf('sha256', $secret, 32, self::KEY_LABEL)), $match[2])) {
            throw new RejectWebhookException(401, 'The signature is wrong.');
        }
    }
}
