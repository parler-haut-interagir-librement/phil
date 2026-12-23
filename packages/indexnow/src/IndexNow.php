<?php

declare(strict_types=1);

namespace Phil\Indexnow;

use Phil\Indexnow\Contract\SubmissionSender;
use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Publishing\Contract\PageEvent;
use Phil\Url\Url;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Tells search engines which addresses changed, in as few requests as it can: the pages that went online, changed or
 * went offline are queued, each address once, then `flush()` submits them, one request per site and per 10 000
 * addresses. A burst of edits to one page makes one address in one request.
 *
 * Only the canonical address of a page is queued, only when it may be indexed — a page marked `noindex` is never
 * told —, and only when it belongs to a site the application declared, with a key that vouches for it. A retired page
 * is told too, so the engines come back and find it gone.
 *
 * Each submission is logged with its host, its count of addresses and what the endpoint answered; nothing of a
 * visitor. A submission the endpoint could not take for now — busy, failed or out of reach — stays queued for the next
 * flush; one it refused for what it holds is dropped.
 *
 * The queue lives in the memory of this object: the process that queued the addresses is the one that flushes them.
 */
final class IndexNow
{
    /** The most addresses kept queued, all sites together, so that an endpoint down for long does not fill memory. */
    public const int MAX_PENDING = 100_000;

    /** @var array<string, Site> */
    private array $sites = [];

    /** @var array<string, array<string, Url>> the queued addresses, by host and written form */
    private array $pending = [];

    private int $pendingCount = 0;

    private readonly LoggerInterface $logger;

    /**
     * @param iterable<Site> $sites
     *
     * @throws InvalidIndexNow when two sites share a host
     */
    public function __construct(
        iterable $sites,
        private readonly SubmissionSender $sender,
        ?LoggerInterface $logger = null,
    ) {
        foreach ($sites as $site) {
            if (isset($this->sites[$site->host])) {
                throw InvalidIndexNow::because(\sprintf('%s is declared twice: a host has one key.', $site->host));
            }

            $this->sites[$site->host] = $site;
        }

        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Queues the canonical address of a page that went online, changed or went offline; tells whether it was queued.
     */
    public function queue(PageEvent $event): bool
    {
        return $event->indexable && $this->queueUrl($event->canonicalUrl);
    }

    /**
     * Queues an address the application knows changed; tells whether it was queued: not when no declared site has
     * its host, when the site's key does not vouch for it, or when the queue is full.
     */
    public function queueUrl(Url $url): bool
    {
        $site = $this->sites[$url->host] ?? null;

        if (null === $site || !$site->key->covers($url)) {
            return false;
        }

        $written = $url->toString();

        if (isset($this->pending[$url->host][$written])) {
            return true;
        }

        if ($this->pendingCount >= self::MAX_PENDING) {
            $this->logger->warning('The IndexNow queue is full, {max} addresses: an address of {host} is not queued.', ['max' => self::MAX_PENDING, 'host' => $url->host]);

            return false;
        }

        $this->pending[$url->host][$written] = $url;
        ++$this->pendingCount;

        return true;
    }

    /**
     * How many addresses wait for the next flush, all sites together.
     */
    public function pending(): int
    {
        return $this->pendingCount;
    }

    /**
     * Submits the queued addresses, one request per site and per 10 000 addresses, and tells what became of each
     * request. Those the endpoint could not take for now stay queued. Every request goes to the same endpoint: once it
     * is out of reach or asks to wait, the rest stays queued too, without a request nor a result.
     *
     * @return list<SubmissionResult>
     */
    public function flush(): array
    {
        $results = [];

        foreach ($this->pending as $host => $urls) {
            foreach (array_chunk($urls, Submission::MAX_URLS, true) as $chunk) {
                $result = $this->sender->send(new Submission($this->sites[$host], $chunk));
                $this->settle($host, $chunk, $result->outcome);
                $results[] = $result;
                $this->log($result);

                if (Outcome::Throttled === $result->outcome || Outcome::Unreachable === $result->outcome) {
                    return $results;
                }
            }
        }

        return $results;
    }

    /**
     * The body of the key file when a request asks for it — the host is a declared site and the path that of its key
     * file —, null otherwise. The application serves it as `text/plain` in UTF-8.
     */
    public function keyFile(string $host, string $path): ?string
    {
        $key = ($this->sites[strtolower($host)] ?? null)?->key;

        return null !== $key && $key->filePath() === $path ? $key->value : null;
    }

    /**
     * Takes a submitted chunk out of the queue, or puts it back last, so that a host refused each time does not hold
     * the others back.
     *
     * @param array<string, Url> $chunk
     */
    private function settle(string $host, array $chunk, Outcome $outcome): void
    {
        $urls = array_diff_key($this->pending[$host], $chunk);
        unset($this->pending[$host]);

        if ($outcome->isRetryable()) {
            $urls += $chunk;
        } else {
            $this->pendingCount -= \count($chunk);
        }

        if ([] !== $urls) {
            $this->pending[$host] = $urls;
        }
    }

    private function log(SubmissionResult $result): void
    {
        $context = ['host' => $result->host, 'urls' => $result->urlCount, 'outcome' => $result->outcome->value, 'status' => $result->status];

        if ($result->outcome->isTaken()) {
            $this->logger->info('IndexNow took {urls} addresses of {host}: {outcome}.', $context);

            return;
        }

        $this->logger->warning('IndexNow did not take {urls} addresses of {host}: {outcome}.', $context);
    }
}
