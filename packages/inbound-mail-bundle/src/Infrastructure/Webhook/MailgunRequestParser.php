<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Webhook;

use Override;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Receives the messages a Mailgun route forwards whole: `forward()` to a URL that ends in `mime`, so that Mailgun posts
 * the raw message as `body-mime`, with the envelope recipients in `recipient`. The post is signed: `signature` is the
 * HMAC-SHA256 of `timestamp` and `token` under the webhook signing key, the secret, and a timestamp older or newer than
 * the tolerance is refused.
 *
 * The size of the form is PHP's (`post_max_size`); a raw message larger than `max_bytes` is refused with 413.
 */
final class MailgunRequestParser extends AbstractRequestParser
{
    public const int MIN_SECRET_BYTES = 16;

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
            throw new RejectWebhookException(500, \sprintf('The secret of the Mailgun webhook is its signing key, at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        $timestamp = $request->request->getString('timestamp');
        $token = $request->request->getString('token');

        if (1 !== preg_match('/^[0-9]{1,12}\z/', $timestamp) || 1 !== preg_match('/^[0-9a-f]{64}\z/', $request->request->getString('signature'))) {
            throw new RejectWebhookException(401, 'The signature is missing or malformed.');
        }

        if (abs($this->clock->now()->getTimestamp() - (int) $timestamp) > $this->tolerance) {
            throw new RejectWebhookException(401, 'The signature is too old or from the future.');
        }

        if (!hash_equals(hash_hmac('sha256', $timestamp.$token, $secret), $request->request->getString('signature'))) { // @phpstan-ignore phil.hmacSecretKey (Mailgun signs under its signing key as given)
            throw new RejectWebhookException(401, 'The signature is wrong.');
        }

        $raw = $request->request->getString('body-mime');

        if ('' === $raw) {
            throw new RejectWebhookException(422, 'The post carries no body-mime: forward to a URL that ends in "mime".');
        }

        if (\strlen($raw) > $this->maxBytes) {
            throw new RejectWebhookException(413, \sprintf('A message is received up to %d bytes.', $this->maxBytes));
        }

        $recipients = array_values(array_filter(array_map(trim(...), explode(',', $request->request->getString('recipient'))), static fn (string $recipient): bool => '' !== $recipient));

        return KeptEvent::of($this->receiver, $raw, $recipients);
    }
}
