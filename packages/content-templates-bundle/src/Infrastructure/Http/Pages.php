<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Renders the bundle's templates, each under `@PhilContentTemplates/`, which an application overrides in
 * `templates/bundles/PhilContentTemplatesBundle/`, with the layout they extend.
 */
final readonly class Pages
{
    public function __construct(
        private Environment $twig,
        private string $layout = '@PhilContentTemplates/layout.html.twig',
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = []): Response
    {
        return new Response($this->twig->render('@PhilContentTemplates/'.$template, ['content_templates_layout' => $this->layout, ...$context]));
    }
}
