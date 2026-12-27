<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Http;

use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\TalkSlides;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The public page of a speaker, and the slides shown to everyone.
 */
final readonly class SpeakerPageController
{
    public function __construct(
        private SpeakerPages $pages,
        private TalkSlides $slides,
        private Environment $twig,
        private string $layout = '@PhilSpeakers/layout.html.twig',
    ) {
    }

    public function page(string $speaker): Response
    {
        return new Response($this->twig->render('@PhilSpeakers/speaker.html.twig', ['layout' => $this->layout, 'page' => $this->pages->page($speaker) ?? throw new NotFoundHttpException()]));
    }

    public function slides(string $slides): StreamedResponse
    {
        return SlidesResponse::of($this->slides, $this->slides->published($slides) ?? throw new NotFoundHttpException());
    }
}
