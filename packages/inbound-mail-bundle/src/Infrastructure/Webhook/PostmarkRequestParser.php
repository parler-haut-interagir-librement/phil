<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Webhook;

use JsonException;
use Override;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Domain\Address;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\RequestBody;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Receives the inbound webhook of Postmark, its server set to include the raw email content (`RawEmail`): the message
 * is read from it, not from the fields Postmark parsed, so that it goes through the same reading and screening as any
 * other. Postmark signs nothing; the webhook's URL carries HTTP Basic credentials, and the secret is them, as
 * `user:password`, at least 32 bytes.
 */
final class PostmarkRequestParser extends AbstractRequestParser
{
    public const int MIN_SECRET_BYTES = 32;

    /**
     * How much larger than the message the JSON may be: Postmark repeats the text, the HTML and the attachments, in
     * base64, beside the raw message.
     */
    public const int JSON_OVERHEAD = 4;

    public function __construct(
        private readonly InboundMailReceiver $receiver,
        private readonly int $maxBytes,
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
            throw new RejectWebhookException(500, \sprintf('The secret of the Postmark webhook is its Basic credentials, "user:password", at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        if (!hash_equals($secret, ($request->getUser() ?? '').':'.($request->getPassword() ?? ''))) {
            throw new RejectWebhookException(401, 'The credentials are wrong.');
        }

        try {
            $body = RequestBody::read($request, min($this->maxBytes * self::JSON_OVERHEAD, Limits::MAX_BYTES));
            $payload = json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (RequestBodyTooLarge $requestBodyTooLarge) {
            throw new RejectWebhookException(413, 'The webhook is too large.', $requestBodyTooLarge);
        } catch (JsonException $jsonException) {
            throw new RejectWebhookException(400, 'The body is not JSON.', $jsonException);
        }

        $raw = \is_array($payload) ? ($payload['RawEmail'] ?? null) : null;

        if (!\is_string($raw) || '' === $raw) {
            throw new RejectWebhookException(422, 'The webhook carries no RawEmail: turn on "Include raw email content" for the server.');
        }

        $recipient = \is_string($payload['OriginalRecipient'] ?? null) ? Address::normalize($payload['OriginalRecipient']) : null;

        return KeptEvent::of($this->receiver, $raw, null === $recipient ? [] : [$recipient]);
    }
}
