<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional\App;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * A public page that shows both menus.
 */
final readonly class SiteController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('site.html.twig'));
    }
}
