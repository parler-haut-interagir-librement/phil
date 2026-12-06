<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Infrastructure\Routing;

use Override;
use Phil\WikiBundle\Application\Contract\PageUrlsInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The addresses of the pages from two routes of the application: the page route takes `wiki` and `slug`, the
 * creation route `wiki` and `title`. An anchor becomes the fragment of the address.
 */
final readonly class RouterPageUrls implements PageUrlsInterface
{
    public function __construct(
        private UrlGeneratorInterface $router,
        private string $pageRoute,
        private string $createRoute,
    ) {
    }

    #[Override]
    public function page(string $wiki, string $slug, ?string $anchor = null): string
    {
        $parameters = ['wiki' => $wiki, 'slug' => $slug];

        if (null !== $anchor) {
            $parameters['_fragment'] = $anchor;
        }

        return $this->router->generate($this->pageRoute, $parameters);
    }

    #[Override]
    public function create(string $wiki, string $title): string
    {
        return $this->router->generate($this->createRoute, ['wiki' => $wiki, 'title' => $title]);
    }
}
