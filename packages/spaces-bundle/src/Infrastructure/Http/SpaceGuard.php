<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Http;

use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\SpaceRef;
use Phil\SpacesBundle\Application\Contract\SpaceKindInterface;
use Phil\SpacesBundle\Application\SpaceKinds;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The one door of every page: the right to manage the very space named by the address, then the CSRF token of a form
 * sent; and what the pages share, their layout and the `303` that follows a change.
 */
final readonly class SpaceGuard
{
    public const string CSRF_TOKEN_ID = 'phil_spaces_manage';

    /** The outcomes a page reports after a change: one of these, never what a crafted link puts in the query string. */
    private const array OUTCOMES = ['enabled', 'disabled', 'settings', 'permissions', 'tabs'];

    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private CsrfTokenManagerInterface $csrfTokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private SpaceKinds $kinds,
        private ModuleLabels $labels,
        private string $layout,
    ) {
    }

    /**
     * The space of the address, once the person is known to manage it. The right comes before the existence: a stranger
     * does not learn which spaces exist, and a person admitted everywhere changes none that does not.
     */
    public function open(Request $request, string $kind, string $id): SpaceRef
    {
        try {
            $space = new SpaceRef($kind, $id);
        } catch (InvalidSpace $invalidSpace) {
            throw new NotFoundHttpException('No such space.', $invalidSpace);
        }

        if (!$this->authorizationChecker->isGranted(SpaceVoter::MANAGE, $space)) {
            $exception = new AccessDeniedException();
            $exception->setAttributes([SpaceVoter::MANAGE]);
            $exception->setSubject($space);

            throw $exception;
        }

        if ($request->isMethod('POST') && !$this->csrfTokens->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_token')))) {
            throw new BadRequestHttpException('The CSRF token is not valid.');
        }

        $this->label($space);

        return $space;
    }

    /**
     * @return array<string, string> the label by role
     */
    public function roles(SpaceRef $space): array
    {
        return array_map($this->labels->text(...), $this->kind($space)->roles());
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(Request $request, SpaceRef $space, string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        $done = $request->query->getString('done');

        return new Response($this->twig->render('@PhilSpaces/'.$template.'.html.twig', $context + [
            'layout' => $this->layout,
            'csrf_token' => $this->csrfTokens->getToken(self::CSRF_TOKEN_ID)->getValue(),
            'space' => $space,
            'space_label' => $this->label($space),
            'space_url' => $this->kind($space)->url($space->id),
            'done' => \in_array($done, self::OUTCOMES, true) ? $done : null,
            'error' => null,
        ]), $status, ['Cache-Control' => 'no-store']);
    }

    public function done(SpaceRef $space, string $outcome, string $fragment = ''): RedirectResponse
    {
        $parameters = ['kind' => $space->kind, 'id' => $space->id, 'done' => $outcome];

        if ('' !== $fragment) {
            $parameters['_fragment'] = $fragment;
        }

        return new RedirectResponse($this->urls->generate(SpaceModulesController::INDEX_ROUTE, $parameters), Response::HTTP_SEE_OTHER);
    }

    private function label(SpaceRef $space): string
    {
        return $this->kind($space)->label($space->id) ?? throw new NotFoundHttpException('No such space.');
    }

    private function kind(SpaceRef $space): SpaceKindInterface
    {
        return $this->kinds->find($space->kind) ?? throw new NotFoundHttpException('No such space.');
    }
}
