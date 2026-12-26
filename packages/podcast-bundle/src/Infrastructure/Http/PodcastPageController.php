<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use Phil\PodcastBundle\Application\PodcastPages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The page of a podcast and the page of an episode.
 */
final readonly class PodcastPageController
{
    public function __construct(
        private PodcastPages $pages,
        private Environment $twig,
        private string $layout = '@PhilPodcast/layout.html.twig',
    ) {
    }

    public function show(Request $request, string $podcast): Response
    {
        $number = filter_var($request->query->all()['page'] ?? 1, \FILTER_VALIDATE_INT);
        $page = \is_int($number) ? $this->pages->podcast($podcast, $number) : null;

        return $this->render('show', $page ?? throw new NotFoundHttpException(), $page->private);
    }

    public function episode(string $podcast, string $episode): Response
    {
        $page = $this->pages->episode($podcast, $episode) ?? throw new NotFoundHttpException();

        return $this->render('episode', $page, $page->private);
    }

    private function render(string $template, object $page, bool $private): Response
    {
        $response = new Response($this->twig->render('@PhilPodcast/'.$template.'.html.twig', ['layout' => $this->layout, 'page' => $page]));

        if ($private) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
