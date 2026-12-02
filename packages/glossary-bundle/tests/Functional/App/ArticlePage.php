<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Functional\App;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * An article whose plain text has its terms linked.
 */
final readonly class ArticlePage
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->createTemplate('<article>{{ text|glossary_link }}</article>')->render(['text' => 'Check the ISBN-13 before the ISBN.']));
    }
}
