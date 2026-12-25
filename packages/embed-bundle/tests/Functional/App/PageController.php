<?php

declare(strict_types=1);

namespace Phil\EmbedBundle\Tests\Functional\App;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Renders the template its route names, with the content security policy it names if any.
 */
final readonly class PageController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(string $template, ?string $policy = null): Response
    {
        return new Response($this->twig->render($template), Response::HTTP_OK, null === $policy ? [] : ['Content-Security-Policy' => $policy]);
    }
}
