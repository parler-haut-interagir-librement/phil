<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Functional\App;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The glossary page of the application, in the locale of its route, with its schema.org description.
 */
final readonly class GlossaryPage
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->createTemplate('{{ glossary_page(context: {title: "Glossary"}) }}{{ glossary_json_ld("Glossary") }}')->render());
    }
}
