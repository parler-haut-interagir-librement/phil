<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Http;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\TargetPolicy;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Names the endpoint on every HTML page that accepts mentions, by a `Link` header, the first place a sending site
 * reads: `Link: <https://example.com/webmention>; rel="webmention"`. Only the main request's successful answers get
 * it, and an answer that names an endpoint already keeps its own.
 */
final readonly class AdvertiseListener
{
    public function __construct(
        private TargetPolicy $targets,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $response = $event->getResponse();

        if (!$event->isMainRequest() || !$response->isSuccessful() || !str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }

        foreach ($response->headers->all('link') as $link) {
            if (1 === preg_match('/rel\s*=\s*"?[^";,]*\bwebmention\b/i', (string) $link)) {
                return;
            }
        }

        try {
            $page = Url::fromString($event->getRequest()->getUri(), allowLocalhost: true);
        } catch (UrlException) {
            return;
        }

        if ($this->targets->accepts($page)) {
            $response->headers->set('Link', \sprintf('<%s>; rel="webmention"', $this->urls->generate(ReceiveController::ROUTE, [], UrlGeneratorInterface::ABSOLUTE_URL)), false);
        }
    }
}
