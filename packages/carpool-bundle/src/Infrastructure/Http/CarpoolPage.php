<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Http;

use Phil\CarpoolBundle\Application\Contract\EventAccess;
use Phil\CarpoolBundle\Application\Contract\MemberIdentity;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * What the pages share: who reads and whether they may, the CSRF token, and responses no cache keeps and no search
 * engine lists, since each is written for one reader.
 *
 * @internal
 */
final readonly class CarpoolPage
{
    public const string CSRF = 'phil_carpool';

    public function __construct(
        private CarpoolRepository $repository,
        private MemberIdentity $identity,
        private EventAccess $access,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private string $layout = '@PhilCarpool/layout.html.twig',
    ) {
    }

    /**
     * @throws NotFoundHttpException when the event has no carpool
     * @throws AccessDeniedException when nobody is signed in, or they do not take part in it
     */
    public function enter(string $event): Visit
    {
        $visit = $this->visit($event);

        return $visit->team || $this->access->takesPart($visit->event, $visit->member) ? $visit : throw new AccessDeniedException();
    }

    /**
     * @throws NotFoundHttpException
     * @throws AccessDeniedException when the member is not of the team
     */
    public function enterAsTeam(string $event): Visit
    {
        $visit = $this->visit($event);

        return $visit->team ? $visit : throw new AccessDeniedException();
    }

    /**
     * @throws InputRefused when the CSRF token is not the right one
     */
    public function check(Request $request): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF, $request->request->getString('_token')))) {
            throw InputRefused::because(Refusal::Csrf);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, Visit $visit, array $context, ?InputRefused $refused = null): Response
    {
        $html = $this->twig->render('@PhilCarpool/'.$template.'.html.twig', [
            'layout' => $this->layout,
            'event' => $visit->event,
            'team' => $visit->team,
            'csrf_token' => $this->csrf->getToken(self::CSRF)->getValue(),
            'refusal' => $refused instanceof InputRefused ? ['key' => $refused->refusal->translationKey(), 'parameters' => $refused->parameters] : null,
            ...$context,
        ]);

        return $this->secure(new Response($html, $refused instanceof InputRefused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param array<string, string> $parameters
     */
    public function redirect(string $route, Visit $visit, array $parameters = []): Response
    {
        return $this->secure(new RedirectResponse($this->urls->generate($route, ['event' => $visit->event->id, ...$parameters]), Response::HTTP_SEE_OTHER));
    }

    /**
     * What was just done, as the address says it after a redirection: only what the page knows how to say.
     *
     * @param list<string> $known
     */
    public static function saved(Request $request, array $known): ?string
    {
        $saved = $request->query->getString('saved');

        return \in_array($saved, $known, true) ? $saved : null;
    }

    private function visit(string $event): Visit
    {
        // First, so that someone who is not signed in does not learn which events exist.
        $member = $this->identity->current() ?? throw new AccessDeniedException();
        $found = $this->repository->event($event);

        if (!$found instanceof CarpoolEvent) {
            throw new NotFoundHttpException();
        }

        return new Visit($found, $member, $this->access->isTeam($found, $member));
    }

    private function secure(Response $response): Response
    {
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
