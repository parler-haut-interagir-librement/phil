<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Infrastructure\Http;

use Phil\ModerationBundle\Application\Appeals;
use Phil\ModerationBundle\Application\Contract\CurrentMember;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Application\StatementsOfReasons;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\StatementOfReasons;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Twig\Environment;

/**
 * The statements of reasons, for the member they are addressed to: the list of theirs, and each one with the decision,
 * its grounds, the facts, the ways to contest it and, when the appeals are on, the form that appeals it and then its
 * outcome. A visitor meets the firewall, as with any denied page; a statement addressed to someone else is not found.
 * Nothing is cached.
 */
final readonly class StatementController
{
    public const string LIST_ROUTE = 'phil_moderation_statements';

    public const string SHOW_ROUTE = 'phil_moderation_statement';

    public const string APPEAL_ROUTE = 'phil_moderation_statement_appeal';

    public const string CSRF_TOKEN_ID = 'phil_moderation_appeal';

    /**
     * @param positive-int $pageSize
     */
    public function __construct(
        private StatementsOfReasons $statements,
        private CurrentMember $currentMember,
        private Environment $twig,
        private string $layout,
        private int $pageSize,
        private ?Appeals $appeals = null,
        private ?CsrfTokenManagerInterface $csrfTokens = null,
        private ?UrlGeneratorInterface $urls = null,
    ) {
    }

    public function list(#[MapQueryString(serializationContext: [AbstractNormalizer::SKIP_INVALID_ATTRIBUTES => true])] PageQuery $query): Response
    {
        $this->member();
        $page = $query->page;
        $total = $this->statements->countMine();

        return $this->render('@PhilModeration/statements.html.twig', [
            'statements' => $this->statements->allMine($this->pageSize, ($page - 1) * $this->pageSize),
            'page' => $page,
            'pages' => max(1, intdiv($total + $this->pageSize - 1, $this->pageSize)),
            'route' => self::LIST_ROUTE,
        ]);
    }

    public function show(string $id): Response
    {
        $this->member();

        return $this->page($this->statement($id));
    }

    public function appeal(Request $request, string $id): Response
    {
        $this->member();
        $statement = $this->statement($id);

        if (!$this->appeals instanceof Appeals || !$this->csrfTokens instanceof CsrfTokenManagerInterface || !$this->urls instanceof UrlGeneratorInterface) {
            throw new NotFoundHttpException('The appeals are off.');
        }

        if (!$this->csrfTokens->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_token')))) {
            throw new BadRequestHttpException('The CSRF token is not valid.');
        }

        try {
            $this->appeals->file($statement->decisionId, $request->request->getString('appeal'));
        } catch (ModerationRefused|InvalidModeration $refused) {
            return $this->page($statement, $refused->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->urls->generate(self::SHOW_ROUTE, ['id' => $statement->id]), Response::HTTP_SEE_OTHER);
    }

    private function statement(string $id): StatementOfReasons
    {
        return $this->statements->mine($id) ?? throw new NotFoundHttpException('No such statement of reasons.');
    }

    private function page(StatementOfReasons $statement, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->render('@PhilModeration/statement.html.twig', [
            'statement' => $statement,
            'redress' => $this->statements->redress(),
            'appeal' => $this->appeals?->forDecision($statement->decisionId),
            'may_appeal' => true === $this->appeals?->mayFile($statement->decisionId),
            'appeal_token' => $this->csrfTokens?->getToken(self::CSRF_TOKEN_ID)->getValue(),
            'appeal_route' => self::APPEAL_ROUTE,
            'error' => $error,
        ], $status);
    }

    private function member(): MemberId
    {
        return $this->currentMember->member() ?? throw new AccessDeniedException('A statement of reasons is for the member it is addressed to.');
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render($template, $context + [
            'layout' => $this->layout,
            'list_route' => self::LIST_ROUTE,
            'show_route' => self::SHOW_ROUTE,
        ]), $status, ['Cache-Control' => 'no-store, private']);
    }
}
