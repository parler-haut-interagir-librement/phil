<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Sending;

use Dom\HTMLDocument;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\HtmlGuard;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Source\Addresses;

/**
 * Finds the Webmention endpoint of a target as the recommendation orders it: the target is read through
 * phil/safe-http, its redirects followed; the first `Link` header with `rel="webmention"` wins, then the first `link`
 * or `a` element of the page with that relation, in document order. The endpoint is resolved against the address that
 * answered — an empty one is that address — and kept only when it is a public http or https address. The body is read
 * only for HTML, within the bytes of the client's limits, and when HtmlGuard accepts its tree.
 */
final readonly class EndpointDiscovery
{
    public const string ACCEPT = 'text/html, application/xhtml+xml;q=0.9, */*;q=0.1';

    public function __construct(
        private SafeHttpClient $client,
    ) {
    }

    /**
     * The endpoint, or null when the target names none, does not answer with 2xx, or names one that is not public.
     */
    public function discover(Url $target): ?Endpoint
    {
        try {
            $response = $this->client->get($target, new ReadRule(self::ACCEPT, ['text/html', 'application/xhtml+xml']));
        } catch (SafeHttpException) {
            return null;
        }

        if (!$response->isSuccessful()) {
            return null;
        }

        foreach ($response->headers['link'] ?? [] as $header) {
            foreach (LinkHeader::webmentionTargets($header) as $href) {
                return $this->endpoint($href, $response->url, DiscoveredBy::LinkHeader);
            }
        }

        if (!HtmlGuard::accepts($response->body)) {
            return null;
        }

        $document = HTMLDocument::createFromString($response->body, \LIBXML_NOERROR, 'UTF-8');

        foreach ($document->querySelectorAll('link[rel][href], a[rel][href]') as $element) {
            $relations = preg_split('/[ \t\n\f\r]++/', strtolower((string) $element->getAttribute('rel')), -1, \PREG_SPLIT_NO_EMPTY);

            if (\is_array($relations) && \in_array('webmention', $relations, true)) {
                return $this->endpoint((string) $element->getAttribute('href'), $response->url, 'link' === $element->localName ? DiscoveredBy::LinkElement : DiscoveredBy::AnchorElement);
            }
        }

        return null;
    }

    private function endpoint(string $href, Url $base, DiscoveredBy $discoveredBy): ?Endpoint
    {
        $url = Addresses::resolve($href, $base);

        return $url instanceof Url ? new Endpoint($url, $discoveredBy) : null;
    }
}
