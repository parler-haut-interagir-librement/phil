<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Http;

use Override;
use Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface;
use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\Url\Url;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches a linked page with Symfony's HTTP client, then reads its `rel="me"` links: a GET of HTML, three redirections
 * at most, five seconds to answer, ten in all, and no more than 512 KiB read. A page that answers otherwise than 200,
 * or with another type than HTML, does not link back.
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
        $html = $this->fetch($page);

        return null !== $html && RelMe::linksBack($html, $page, $target);
    }

    /**
     * The page's HTML, or null when it cannot be read.
     */
    public function fetch(Url $url): ?string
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

                    return substr($html, 0, RelMe::MAX_BYTES);
                }
            }

            return $html;
        } catch (ExceptionInterface) {
            return null;
        }
    }
}
