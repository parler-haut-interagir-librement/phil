<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\RateLimiter;

use Phil\RateLimit\Exception\StoreUnavailable;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * How many bookings one network asks for in a while, whatever the type: without it, one visitor could hold every start
 * of a week. A network is an IPv4 address, or the /64 of an IPv6 one. The count is kept under a keyed hash, never the
 * address; when the store does not keep it, the booking is refused.
 */
final readonly class GuestRateLimiter
{
    /** The seconds to wait before trying a store that did not answer again. */
    private const string STORE_DELAY = '60';

    private string $key;

    public function __construct(
        private RateLimiterFactoryInterface $limiter,
        #[SensitiveParameter]
        string $secret,
    ) {
        $this->key = hash_hkdf('sha256', $secret, 32, 'phil_booking.guest_limiter');
    }

    /**
     * Counts a booking asked for.
     *
     * @phpstan-impure
     *
     * @return ?string the `Retry-After` header of the refusal; null within the limit
     */
    public function retryAfter(Request $request): ?string
    {
        $address = $request->getClientIp() ?? '';
        $network = IpUtils::checkIp($address, '::/0') ? IpUtils::anonymize($address, 0, 8) : $address;

        try {
            $limit = $this->limiter->create(hash_hmac('sha256', $network, $this->key))->consume();
        } catch (StoreUnavailable) {
            return self::STORE_DELAY;
        }

        // An HTTP date: the limiter keeps its own time, not the application's clock.
        return $limit->isAccepted() ? null : gmdate('D, d M Y H:i:s \G\M\T', $limit->getRetryAfter()->getTimestamp());
    }
}
