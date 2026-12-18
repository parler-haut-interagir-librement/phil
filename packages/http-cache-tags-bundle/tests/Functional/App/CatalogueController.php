<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Tests\Functional\App;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * A catalogue in French or English, by `Accept-Language`, with a privacy banner rendered inline that reads `Sec-GPC`.
 */
final readonly class CatalogueController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function show(Request $request): Response
    {
        return new Response($this->twig->render('catalogue.html.twig', ['language' => $request->getPreferredLanguage(['fr', 'en'])]), Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=600']);
    }

    public function banner(Request $request): Response
    {
        $refused = '1' === $request->headers->get('Sec-GPC');

        return new Response($refused ? 'GPC' : 'Ask', Response::HTTP_OK, ['Cache-Control' => 'public, s-maxage=120', 'Vary' => 'Sec-GPC']);
    }
}
