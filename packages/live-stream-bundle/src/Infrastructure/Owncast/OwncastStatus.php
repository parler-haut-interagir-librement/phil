<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Infrastructure\Owncast;

use Phil\LiveStreamBundle\Application\Contract\LiveStatus;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Whether an Owncast server is on the air, from the `online` field of its public `/api/status`.
 */
final readonly class OwncastStatus implements LiveStatus
{
    public function __construct(
        private HttpClientInterface $client,
        private float $timeout = 5.0,
    ) {
    }

    public function isLive(Channel $channel): ?bool
    {
        $url = $channel->statusUrl();

        if (null === $url) {
            return null;
        }

        try {
            // toArray() throws on a status other than 2xx, a redirection included.
            $online = $this->client->request('GET', $url, [
                'timeout' => $this->timeout,
                'max_redirects' => 0,
                'headers' => ['Accept' => 'application/json'],
            ])->toArray()['online'] ?? null;
        } catch (ExceptionInterface) {
            return null;
        }

        return \is_bool($online) ? $online : null;
    }
}
