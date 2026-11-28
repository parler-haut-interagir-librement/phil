<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Functional\App;

use DateTimeImmutable;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;
use Phil\ContentAccessBundle\Tests\Fixtures\Article;
use Phil\ContentAccessBundle\Tests\Fixtures\Policies;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;

/**
 * The pages of an application: an article read through the Twig functions, its cache headers and the 404 of a hidden
 * one, and a download only a reader of the whole content gets.
 */
final readonly class ArticleController
{
    private const array BLOCKS = [
        ['type' => 'paragraph', 'data' => ['text' => 'Free part']],
        ['type' => 'access-cut'],
        ['type' => 'paragraph', 'data' => ['text' => 'Paid part']],
    ];

    public function __construct(
        private ContentAccess $access,
        private DecisionResponses $responses,
        private AuthorizationCheckerInterface $authorization,
        private Environment $twig,
    ) {
    }

    public function show(string $id): Response
    {
        $article = $this->article($id);
        $decision = $this->access->decide($article);
        $this->responses->assertVisible($decision);
        $response = new Response($this->twig->render('article.html.twig', ['article' => $article, 'blocks' => self::BLOCKS]));
        $response->setPublic();
        $response->setSharedMaxAge(3600);

        return $this->responses->cache($response, $decision);
    }

    public function download(string $id): Response
    {
        $article = $this->article($id);

        if (!$this->authorization->isGranted(ContentAccessVoter::VIEW, $article)) {
            throw new NotFoundHttpException();
        }

        if (!$this->authorization->isGranted(ContentAccessVoter::READ, $article)) {
            return new Response('Locked', Response::HTTP_FORBIDDEN);
        }

        return new Response('The file');
    }

    private function article(string $id): Article
    {
        return match ($id) {
            'free' => new Article($id, AccessPolicy::public()),
            'gold' => new Article($id, Policies::feature('tier:gold')),
            'early' => new Article($id, AccessPolicy::members()->withPublicFrom(new DateTimeImmutable('2026-11-28 11:00:00 UTC'))),
            'lesson' => new Article($id, Policies::fact('lesson.done')),
            default => throw new NotFoundHttpException(),
        };
    }
}
