<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * `/robots.txt` (RFC 9309): the configured groups, then the `Sitemap` line of the host asked, so that each domain — a
 * channel of a shop, a language on its own domain — announces its own sitemap.
 *
 * The line names the index the routes of the bundle serve; without them, `/sitemap.xml` at the root, where
 * `phil:sitemap:dump` writes it. A `Disallow` hides a page from robots without removing it from search results:
 * a record kept out of search engines needs its `noindex` read, never a `Disallow`.
 */
final readonly class RobotsController
{
    public const string ROUTE = 'phil_sitemap_robots';

    /**
     * @param list<array{user_agents: list<string>, allow: list<string>, disallow: list<string>}> $groups
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
        private array $groups,
        private int $maxAge,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $text = '';

        foreach ($this->groups as $group) {
            foreach ($group['user_agents'] as $userAgent) {
                $text .= 'User-agent: '.$userAgent."\n";
            }

            foreach ($group['allow'] as $path) {
                $text .= 'Allow: '.$path."\n";
            }

            foreach ($group['disallow'] as $path) {
                $text .= 'Disallow: '.$path."\n";
            }

            // A group without rules still says so: an empty Disallow allows everything.
            if ([] === $group['allow'] && [] === $group['disallow']) {
                $text .= "Disallow:\n";
            }

            $text .= "\n";
        }

        $response = new Response($text.'Sitemap: '.$this->sitemap($request)."\n", Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);

        if ($this->maxAge > 0) {
            $response->setPublic();
            $response->setMaxAge($this->maxAge);
        }

        return $response;
    }

    private function sitemap(Request $request): string
    {
        try {
            return $this->urls->generate(SitemapController::INDEX_ROUTE, [], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (RouteNotFoundException) {
            return $request->getSchemeAndHttpHost().$request->getBasePath().'/sitemap.xml';
        }
    }
}
