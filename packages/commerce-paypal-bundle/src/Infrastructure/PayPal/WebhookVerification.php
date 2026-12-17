<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use InvalidArgumentException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;

/**
 * Verifies a webhook as PayPal signed it, by asking PayPal: the five `PayPal-*` transmission headers, the id of the
 * webhook the application created, and the event, sent to `/v1/notifications/verify-webhook-signature`, which answers
 * `SUCCESS` for a delivery of PayPal to that webhook and nothing else.
 *
 * The event is sent as received, byte for byte, inside the request: PayPal signs a checksum of the body it posted, which
 * an event decoded and encoded again would no longer match. The headers are checked first, and the certificate's address
 * must be PayPal's, so that a forged request costs nothing but its refusal.
 */
final readonly class WebhookVerification
{
    public const string AUTH_ALGO = 'paypal-auth-algo';

    public const string CERT_URL = 'paypal-cert-url';

    public const string TRANSMISSION_ID = 'paypal-transmission-id';

    public const string TRANSMISSION_SIG = 'paypal-transmission-sig';

    public const string TRANSMISSION_TIME = 'paypal-transmission-time';

    private const string PATH = '/v1/notifications/verify-webhook-signature';

    /** The header, the request field it goes to, and the shape of its value. */
    private const array HEADERS = [
        self::AUTH_ALGO => ['auth_algo', '/^[A-Za-z0-9]{1,32}$/D'],
        self::CERT_URL => ['cert_url', '#^https://api(?:-m)?(?:\.sandbox)?\.paypal\.com/[\x21-\x7E]{1,1000}$#D'],
        self::TRANSMISSION_ID => ['transmission_id', '/^[A-Za-z0-9-]{1,64}$/D'],
        self::TRANSMISSION_SIG => ['transmission_sig', '#^[A-Za-z0-9+/]{1,2048}={0,2}$#D'],
        self::TRANSMISSION_TIME => ['transmission_time', '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?Z$/D'],
    ];

    /**
     * @param string $webhookId the id PayPal gave the webhook the application created, which only its deliveries name
     */
    public function __construct(
        private PayPalApi $api,
        private string $webhookId,
    ) {
        if (!PayPalIds::is($webhookId)) {
            throw new InvalidArgumentException('A PayPal webhook id is 1 to 64 letters, digits or "-".');
        }
    }

    /**
     * @param array<string, list<string>> $headers the request's headers, names in lowercase
     *
     * @throws InvalidNotification when a header is missing or malformed, the body is no event, or PayPal does not
     *                             verify the signature
     * @throws PayPalException     when PayPal cannot be reached or fails: the webhook then fails, and PayPal sends the
     *                             notification again
     */
    public function verify(string $payload, array $headers): PayPalEvent
    {
        $fields = [];

        foreach (self::HEADERS as $header => [$field, $shape]) {
            $values = $headers[$header] ?? [];

            if (1 !== \count($values) || 1 !== preg_match($shape, $values[0])) {
                throw InvalidNotification::because(\sprintf('A PayPal webhook carries one well-formed %s header.', $header));
            }

            $fields[$field] = $values[0];
        }

        $event = PayPalEvent::fromPayload($payload);
        $fields['webhook_id'] = $this->webhookId;
        // The payload decoded as an event: it is JSON, and goes in as it came.
        $body = substr(json_encode($fields, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), 0, -1).',"webhook_event":'.$payload.'}';

        try {
            $status = $this->api->post(self::PATH, $body)->string('verification_status');
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            // A request PayPal refuses as malformed is a notification it will never verify; its own failure is retried.
            if ($payPalRequestFailed->status >= 400 && $payPalRequestFailed->status < 500) {
                throw InvalidNotification::because('PayPal refused to verify the webhook.');
            }

            throw $payPalRequestFailed;
        }

        if ('SUCCESS' !== $status) {
            throw InvalidNotification::because("PayPal did not verify the webhook's signature.");
        }

        return $event;
    }
}
