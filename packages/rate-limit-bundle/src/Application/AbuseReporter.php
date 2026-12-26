<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application;

use Phil\RateLimitBundle\Application\Contract\AbuseMemory;
use Phil\RateLimitBundle\Application\Contract\ClientAnonymizer;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * The common channel of abuse: the refusals and bans of this bundle, and what other packages detect — a robot verdict,
 * a spam check failed, a signature refused —, reported as one `AbuseDetected` event and one warning on the `abuse` log
 * channel, where an alert can listen.
 *
 * The client is the anonymized network of the request's address, never the address. Every report is dispatched; the
 * log keeps one line per kind, client and route each window, so that a flood makes one line and one alert, not
 * thousands. Without a memory, or with one that fails, every report is logged.
 */
final readonly class AbuseReporter
{
    public const string MESSAGE = 'Abuse detected: {kind}.';

    public function __construct(
        private ?LoggerInterface $logger = null,
        private ?EventDispatcherInterface $events = null,
        private ?ClientAnonymizer $anonymizer = null,
        private ?AbuseMemory $memory = null,
        /** How long a report already logged is kept out of the log, in seconds. */
        private int $window = 60,
    ) {
    }

    /**
     * @param string                     $kind    "<package>.<what>", such as `spam_protection.honeypot`
     * @param Request|null               $request the request of the abuse, for its client and route
     * @param array<string, scalar|null> $details what the package adds, never a personal datum
     */
    public function report(string $kind, ?Request $request = null, array $details = []): void
    {
        $route = $request?->attributes->get('_route');
        $abuse = new AbuseDetected($kind, $this->clientOf($request), \is_string($route) ? $route : null, $details);

        $this->events?->dispatch($abuse);

        if (!$this->logger instanceof LoggerInterface) {
            return;
        }

        if ($this->memory instanceof AbuseMemory && !$this->isNew($this->memory, $abuse->kind."\0".$abuse->client."\0".$abuse->route)) {
            return;
        }

        $this->logger->warning(self::MESSAGE, ['kind' => $abuse->kind, 'client' => $abuse->client, 'route' => $abuse->route] + $abuse->details);
    }

    /**
     * A memory that fails says nothing: an exception here would answer the refused visitor a 500.
     */
    private function isNew(AbuseMemory $memory, string $fingerprint): bool
    {
        try {
            return $memory->isNew($fingerprint, $this->window);
        } catch (Throwable) {
            return true;
        }
    }

    private function clientOf(?Request $request): ?string
    {
        $address = $request?->getClientIp();

        return null === $address ? null : $this->anonymizer?->anonymize($address);
    }
}
