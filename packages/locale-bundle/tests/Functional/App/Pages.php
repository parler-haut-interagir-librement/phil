<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Functional\App;

use Locale;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

final readonly class Pages
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function page(): Response
    {
        return new Response($this->twig->render('page.html.twig'), headers: ['Cache-Control' => 'public, max-age=60']);
    }

    public function missing(): never
    {
        throw new NotFoundHttpException();
    }

    public function fragment(): Response
    {
        return new Response($this->twig->render('fragment.html.twig', ['php' => Locale::getDefault()]));
    }
}
