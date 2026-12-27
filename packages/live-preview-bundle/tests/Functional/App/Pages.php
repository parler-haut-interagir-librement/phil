<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional\App;

use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The pages of the application: the form of an article beside its preview, and the sign-in.
 */
final readonly class Pages
{
    public function __construct(
        private ArticleRepository $articles,
        private FormFactoryInterface $forms,
        private Environment $twig,
    ) {
    }

    public function edit(?string $id = null): Response
    {
        $article = null === $id ? new Article() : $this->articles->find($id);

        return new Response($this->twig->render('edit.html.twig', [
            'article' => $article,
            'form' => $this->forms->create(ArticleType::class, $article, ['csrf_protection' => false])->createView(),
        ]));
    }

    public function login(): Response
    {
        return new Response($this->twig->render('login.html.twig'));
    }
}
