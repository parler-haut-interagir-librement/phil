<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use InvalidArgumentException;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * Verifies the `Stripe-Signature` header of a webhook: `t=<timestamp>,v1=<signature>[,v1=…]`, each signature an
 * HMAC-SHA256, in hexadecimal, of `<timestamp>.<body>` under the endpoint's signing secret.
 *
 * - The body is verified as it came, byte for byte, before anything reads it; past 1 MiB it is refused unread.
 * - A timestamp older than the tolerance is refused, so a recorded notification cannot be sent again later; one
 *   further ahead than the tolerance is refused too.
 * - Every signature of the header is compared with every secret, each in constant time: while a secret is rolled,
 *   Stripe signs with the old and the new one, and the configuration may hold both.
 */
final readonly class WebhookSignature
{
    public const string HEADER = 'stripe-signature';

    public const int DEFAULT_TOLERANCE = 300;

    public const int MAX_PAYLOAD = 1_048_576;

    private const int MAX_HEADER = 4096;

    private const int MAX_SIGNATURES = 8;

    /** @var non-empty-list<string> */
    private array $secrets;

    /**
     * @param list<?string> $secrets   the endpoint's signing secrets, `whsec_…`: the current one, and the next while it
     *                                 is rolled; an empty or null one, an environment variable left unset, is left out
     * @param int           $tolerance the seconds a timestamp may be away from the clock
     */
    public function __construct(
        #[SensitiveParameter]
        array $secrets,
        private ClockInterface $clock,
        private int $tolerance = self::DEFAULT_TOLERANCE,
    ) {
        $secrets = array_values(array_filter($secrets, static fn (?string $secret): bool => null !== $secret && '' !== $secret));

        if ([] === $secrets || \count($secrets) > 4) {
            throw new InvalidArgumentException('A webhook endpoint is verified with one to four signing secrets.');
        }

        foreach ($secrets as $secret) {
            if (1 !== preg_match('/^whsec_[\x21-\x7E]{16,250}$/D', $secret)) {
                throw new InvalidArgumentException('A Stripe signing secret starts with "whsec_", then 16 visible ASCII characters or more.');
            }
        }

        if ($tolerance < 1 || $tolerance > 3600) {
            throw new InvalidArgumentException('The tolerance of a webhook timestamp is 1 to 3600 seconds.');
        }

        $this->secrets = $secrets;
    }

    /**
     * Whether the request carries Stripe's signature header, before it is verified.
     *
     * @param array<string, list<string>> $headers names in lowercase
     */
    public static function present(array $headers): bool
    {
        return [] !== ($headers[self::HEADER] ?? []);
    }

    /**
     * @param array<string, list<string>> $headers names in lowercase
     *
     * @throws InvalidNotification when the header is missing or malformed, the timestamp is out of the tolerance, or no
     *                             signature verifies under any secret
     */
    public function verify(string $payload, array $headers): void
    {
        $values = $headers[self::HEADER] ?? [];

        if (1 !== \count($values) || \strlen($values[0]) > self::MAX_HEADER) {
            throw InvalidNotification::because('A Stripe notification carries one Stripe-Signature header.');
        }

        if (\strlen($payload) > self::MAX_PAYLOAD) {
            throw InvalidNotification::because('A Stripe notification is 1 MiB at most.');
        }

        [$timestamp, $signatures] = $this->parse($values[0]);
        $now = $this->clock->now()->getTimestamp();

        if ($timestamp < $now - $this->tolerance || $timestamp > $now + $this->tolerance) {
            throw InvalidNotification::because('The timestamp of a Stripe notification is out of the tolerance.');
        }

        $verified = false;

        foreach ($this->secrets as $signingSecret) {
            $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $signingSecret);

            foreach ($signatures as $signature) {
                $verified = hash_equals($expected, $signature) || $verified;
            }
        }

        if (!$verified) {
            throw InvalidNotification::because('No signature of the Stripe notification verifies.');
        }
    }

    /**
     * @return array{int, non-empty-list<string>}
     */
    private function parse(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $item) {
            [$key, $value] = explode('=', trim($item), 2) + [1 => ''];

            if ('t' === $key) {
                if (null !== $timestamp || 1 !== preg_match('/^[1-9]\d{0,11}$/D', $value)) {
                    throw InvalidNotification::because('A Stripe-Signature header carries one timestamp, in seconds.');
                }

                $timestamp = (int) $value;
            } elseif ('v1' === $key && 1 === preg_match('/^[0-9a-f]{64}$/D', $value)) {
                $signatures[] = $value;
            }
        }

        if (null === $timestamp || [] === $signatures || \count($signatures) > self::MAX_SIGNATURES) {
            throw InvalidNotification::because('A Stripe-Signature header carries a timestamp and one to eight v1 signatures.');
        }

        return [$timestamp, $signatures];
    }
}
