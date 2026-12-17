<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Application;

use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransferBundle\Application\Exception\ForeignPackage;
use Phil\ContentTransferBundle\Application\Exception\PullFailed;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;

/**
 * Pulls a package from the export of a configured source site, through phil/safe-http: no private network, each
 * redirect checked, time and bytes bounded. The token goes to the source's own scheme, host and port only, never to a
 * redirect elsewhere, and only over HTTPS: an export the configuration let through on HTTP is refused before sending. What comes back is received as a file would be: read without trust, then kept.
 */
final readonly class PackagePuller
{
    private const string JSON = 'application/json';

    /** @var array<string, PackageSource> */
    private array $sources;

    /**
     * @param iterable<PackageSource> $sources
     * @param SafeHttpClient          $client  whose limits let a package of `PackageJson::MAX_BYTES` through: a longer
     *                                         answer is cut, and refused
     */
    public function __construct(
        iterable $sources,
        private ContentTransfers $transfers,
        private SafeHttpClient $client,
    ) {
        $byName = [];

        foreach ($sources as $source) {
            $byName[$source->name] = $source;
        }

        $this->sources = $byName;
    }

    /**
     * @param non-empty-list<ItemRef> $roots
     *
     * @throws PullFailed     when the source is unknown or its export not on HTTPS, or its answer is not a package
     * @throws InvalidPackage when the package's parts do not agree
     * @throws ForeignPackage when the package names another site than the source's
     */
    public function pull(string $source, array $roots, int $depth = 3): Receipt
    {
        $site = $this->sources[$source] ?? throw PullFailed::unknownSource($source);
        $url = $site->exportUrl(array_map(static fn (ItemRef $root): string => $root->key(), $roots), $depth);

        if (!PackageSource::carriesTokenSafely($url, $site->allowLocalhost)) {
            throw PullFailed::insecure($source);
        }

        try {
            $response = $this->client->send('GET', $url, ['Authorization' => 'Bearer '.$site->token], '', new ReadRule(self::JSON, [self::JSON]));
        } catch (SafeHttpException $safeHttpException) {
            throw PullFailed::unreachable($source, $safeHttpException);
        }

        if (200 !== $response->status) {
            throw PullFailed::status($source, $response->status);
        }

        if (self::JSON !== $response->mediaType()) {
            throw PullFailed::notJson($source, $response->mediaType());
        }

        if (!$response->complete) {
            throw PullFailed::truncated($source);
        }

        return $this->transfers->receive($response->body, $source, $site->origin, $site->allowLocalhost);
    }

    /**
     * @return list<string>
     */
    public function sources(): array
    {
        return array_keys($this->sources);
    }
}
