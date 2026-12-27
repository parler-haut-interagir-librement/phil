<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Functional\App;

use Override;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Phil\LivePreviewBundle\Tests\Functional\App\Entity\Article;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

/**
 * The target of `doc/usage.md`, on the classes of this application.
 */
final readonly class ArticlePreview implements PreviewTarget
{
    public function __construct(
        private ArticleRepository $articles,
        private FormFactoryInterface $forms,
        private Environment $twig,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'article';
    }

    #[Override]
    public function modes(): array
    {
        return [
            new PreviewMode('page', new TranslatableMessage('Page')),
            new PreviewMode('card', new TranslatableMessage('Card'), checked: false),
        ];
    }

    #[Override]
    public function subject(?string $id): ?object
    {
        return null === $id ? new Article() : $this->articles->find($id);
    }

    #[Override]
    public function render(object $subject, PreviewRequest $request): PreviewPage
    {
        \assert($subject instanceof Article);
        $article = clone $subject;
        $this->forms->create(ArticleType::class, $article, ['csrf_protection' => false])
            ->submit($request->form('article'));

        return new PreviewPage($this->twig->render('article/'.$request->mode->name.'.html.twig', ['article' => $article]));
    }
}
