<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Renders the bundle's templates, each under `@PhilShareLinks/`, which an application overrides in
 * `templates/bundles/PhilShareLinksBundle/`, with the layout they extend.
 */
final readonly class Pages
{
    public function __construct(
        private Environment $twig,
        private string $layout = '@PhilShareLinks/layout.html.twig',
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render('@PhilShareLinks/'.$template, ['share_links_layout' => $this->layout, ...$context]), $status);
    }
}
