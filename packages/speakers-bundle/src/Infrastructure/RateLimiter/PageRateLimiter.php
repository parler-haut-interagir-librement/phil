<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\RateLimiter;

use Phil\RateLimit\Exception\StoreUnavailable;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * One limit of a public page: how many forms one person, one network or one address sends in a while.
 *
 * The count is kept under a keyed hash: the store never holds an address. When the store does not keep the count, the
 * form is refused: a limit that counts nothing would let everything through.
 */
final readonly class PageRateLimiter
{
    /** The usage label the key is derived under, by HKDF-SHA256, from the secret given. */
    public const string USAGE = 'phil_speakers.page_limiter';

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
     * Counts a form.
     *
     * @phpstan-impure
     *
     * @return string|null the `Retry-After` header of the refusal; null when the form is within the limit
     */
    public function retryAfter(string $sender): ?string
    {
        try {
            $limit = $this->limiter->create(hash_hmac('sha256', $sender, $this->key))->consume();
        } catch (StoreUnavailable) {
            // Refused rather than let through uncounted: the page says 429, which its owner sees in the access log.
            return self::STORE_DELAY;
        }

        // An HTTP date: the limiter keeps its own time, not the application's clock.
        return $limit->isAccepted() ? null : gmdate('D, d M Y H:i:s \G\M\T', $limit->getRetryAfter()->getTimestamp());
    }

    /**
     * Someone the application knows, never taken for a network.
     */
    public static function person(string $person): string
    {
        return 'person:'.$person;
    }

    /**
     * An IPv4 address, or the /64 of an IPv6 one, inside which a single host changes its address at will.
     */
    public static function network(Request $request): string
    {
        $address = $request->getClientIp() ?? '';

        return 'network:'.(IpUtils::checkIp($address, '::/0') ? IpUtils::anonymize($address, 0, 8) : $address);
    }
}
