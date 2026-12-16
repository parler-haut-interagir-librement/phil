<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Http;

use Override;
use Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface;
use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Uri\WhatWg\Url as WhatWgUrl;

/**
 * Fetches a linked page with Symfony's HTTP client, then reads its `rel="me"` links: a GET of HTML, three redirections
 * at most, five seconds to answer, ten in all, and no more than 512 KiB read. A page that answers otherwise than 200,
 * or with another type than HTML, does not link back. Nor does a page reached by a redirection to another origin: its
 * links prove nothing of the address the member gave, only an upgrade from `http` to `https` on the same host is
 * followed. The page's relative links are resolved against the address it was served from, after the redirections.
 *
 * The bundle gives it a client wrapped in `NoPrivateNetworkHttpClient`: a link to a private address, or a redirection
 * to one, is never fetched. An application that builds it by hand wraps its client the same way.
 */
final readonly class HttpLinkChecker implements LinkCheckerInterface
{
    public const string USER_AGENT = 'profiles-bundle link verification';

    public function __construct(
        private HttpClientInterface $client,
        private string $userAgent = self::USER_AGENT,
    ) {
    }

    #[Override]
    public function linksBack(Url $page, Url $target): bool
    {
        $read = $this->read($page);

        return null !== $read && RelMe::linksBack($read[0], $read[1], $target);
    }

    /**
     * The page's HTML, or null when it cannot be read or was served from another origin.
     */
    public function fetch(Url $url): ?string
    {
        return $this->read($url)[0] ?? null;
    }

    /**
     * The page's HTML and the address it was served from, or null.
     *
     * @return array{string, Url}|null
     */
    private function read(Url $url): ?array
    {
        try {
            $response = $this->client->request('GET', $url->toString(), [
                'headers' => ['Accept' => 'text/html, application/xhtml+xml;q=0.9', 'User-Agent' => $this->userAgent],
                'max_redirects' => 3,
                'timeout' => 5,
                'max_duration' => 10,
            ]);

            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $served = $this->servedFrom($url, $response->getInfo('url'));

            if (!$served instanceof Url) {
                $response->cancel();

                return null;
            }

            $type = strtolower($response->getHeaders()['content-type'][0] ?? '');

            if (!str_starts_with($type, 'text/html') && !str_starts_with($type, 'application/xhtml+xml')) {
                $response->cancel();

                return null;
            }

            $html = '';

            foreach ($this->client->stream($response) as $chunk) {
                $html .= $chunk->getContent();

                if (\strlen($html) >= RelMe::MAX_BYTES) {
                    $response->cancel();

                    return [substr($html, 0, RelMe::MAX_BYTES), $served];
                }
            }

            return [$html, $served];
        } catch (ExceptionInterface) {
            return null;
        }
    }

    /**
     * The address the client ended on, when it is of the same origin as the one asked for, or its `https` upgrade.
     */
    private function servedFrom(Url $asked, mixed $final): ?Url
    {
        try {
            $served = Url::fromString(\is_string($final) ? $final : '');
        } catch (InvalidUrl) {
            return null;
        }

        // Both read already as addresses by phil/url: the parser cannot refuse them.
        $from = new WhatWgUrl($asked->toString());
        $to = new WhatWgUrl($served->toString());

        if ($from->getAsciiHost() !== $to->getAsciiHost() || $from->getPort() !== $to->getPort()) {
            return null;
        }

        return $from->getScheme() === $to->getScheme() || 'http' === $from->getScheme() ? $served : null;
    }
}
