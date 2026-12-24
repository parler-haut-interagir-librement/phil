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
 * Sends the mentions of a page of the site: for each target, its endpoint is discovered, then the source and the target
 * are posted to it, form-encoded, through phil/safe-http, which follows no redirect for a `POST`.
 *
 * `sendFor()` reads the links of the page's content — the `a` and `area` elements — and sends to each public target of
 * another host, once each, up to a ceiling; a content whose tree HtmlGuard refuses names none. On an update, the application gives the content as it was too: a target
 * the new content no longer links to is told, so that its receiver removes the mention. On a deletion, the page
 * answers 410 and the application gives the old content alone.
 */
final readonly class Sender
{
    /**
     * @param positive-int $maxTargets
     */
    public function __construct(
        private SafeHttpClient $client,
        private EndpointDiscovery $discovery,
        private int $maxTargets,
    ) {
    }

    public function send(Url $source, Url $target): SendResult
    {
        $endpoint = $this->discovery->discover($target);

        if (!$endpoint instanceof Endpoint) {
            return new SendResult($target, SendOutcome::NoEndpoint);
        }

        $body = http_build_query(['source' => $source->toString(), 'target' => $target->toString()], '', '&', \PHP_QUERY_RFC1738);

        try {
            $response = $this->client->send('POST', $endpoint->url, ['Content-Type' => 'application/x-www-form-urlencoded'], $body, new ReadRule('text/plain, */*;q=0.1', ['text/plain']));
        } catch (SafeHttpException) {
            return new SendResult($target, SendOutcome::Failed, $endpoint);
        }

        return new SendResult($target, $response->isSuccessful() ? SendOutcome::Accepted : SendOutcome::Refused, $endpoint, $response->status);
    }

    /**
     * Sends to every target of the content, and of its previous version when given.
     *
     * @return list<SendResult> one by target, in the order of the links
     */
    public function sendFor(Url $source, string $html, string $previousHtml = ''): array
    {
        $results = [];

        foreach ($this->targets($source, $html, $previousHtml) as $target) {
            $results[] = $this->send($source, $target);
        }

        $this->client->reset();

        return $results;
    }

    /**
     * The targets of the content and of its previous version: public, of another host than the source, once each
     * without their fragment, at most the ceiling.
     *
     * @return list<Url>
     */
    public function targets(Url $source, string $html, string $previousHtml = ''): array
    {
        $targets = [];

        foreach ([$html, $previousHtml] as $content) {
            if ('' === $content || !HtmlGuard::accepts($content)) {
                continue;
            }

            foreach (HTMLDocument::createFromString($content, \LIBXML_NOERROR, 'UTF-8')->querySelectorAll('a[href], area[href]') as $link) {
                $target = Addresses::resolve((string) $link->getAttribute('href'), $source);

                if (!$target instanceof Url || $target->host === $source->host) {
                    continue;
                }

                $targets[Addresses::withoutFragment($target)] ??= $target;

                if (\count($targets) >= $this->maxTargets) {
                    return array_values($targets);
                }
            }
        }

        return array_values($targets);
    }
}
