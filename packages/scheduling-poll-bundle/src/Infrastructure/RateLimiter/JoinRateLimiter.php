<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Infrastructure\RateLimiter;

use Phil\RateLimit\Exception\StoreUnavailable;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The limit of the public page of a poll: how many people join it from one network in a while. A network is an IPv4
 * address, or the /64 of an IPv6 one, inside which a single host changes its address at will.
 *
 * The count is kept under a keyed hash: the store never holds an address. When the store does not keep the count, the
 * form is refused: a limit that counts nothing would let everything through.
 */
final readonly class JoinRateLimiter
{
    /** The usage label the key is derived under, by HKDF-SHA256, from the secret given. */
    public const string USAGE = 'phil_scheduling_poll.join_limiter';

    /** The seconds to wait before trying a store that did not answer again. */
    private const string STORE_DELAY = '60';

    /** The key of this usage alone: no other usage of the same secret gives the same hash. */
    private string $key;

    public function __construct(
        private RateLimiterFactoryInterface $limiter,
        #[SensitiveParameter]
        string $secret,
    ) {
        $this->key = hash_hkdf('sha256', $secret, 32, self::USAGE);
    }

    /**
     * Counts a form that joins a poll.
     *
     * @phpstan-impure
     *
     * @return string|null the `Retry-After` header of the refusal; null when the form is within the limit
     */
    public function retryAfter(Request $request, string $poll): ?string
    {
        $address = $request->getClientIp() ?? '';
        $network = IpUtils::checkIp($address, '::/0') ? IpUtils::anonymize($address, 0, 8) : $address;

        try {
            $limit = $this->limiter->create(hash_hmac('sha256', $poll."\n".$network, $this->key))->consume();
        } catch (StoreUnavailable) {
            return self::STORE_DELAY;
        }

        // An HTTP date: the limiter keeps its own time, not the application's clock.
        return $limit->isAccepted() ? null : gmdate('D, d M Y H:i:s \G\M\T', $limit->getRetryAfter()->getTimestamp());
    }
}
