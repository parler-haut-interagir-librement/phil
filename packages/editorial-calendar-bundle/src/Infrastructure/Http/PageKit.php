<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Http;

use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * What the pages share: who may see them, their token, their headers.
 *
 * @internal
 */
final readonly class PageKit
{
    public const string CSRF = 'phil_editorial_calendar';

    public function __construct(
        private CalendarAccess $access,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
        private CsrfTokenManagerInterface $csrf,
        private string $layout = '@PhilEditorialCalendar/layout.html.twig',
    ) {
    }

    /**
     * Who may not see the calendar reads the same 404 as for a page that does not exist.
     */
    public function open(): void
    {
        if (!$this->access->mayView()) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * @throws InputRefused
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
    public function page(string $template, array $context, ?InputRefused $refused = null): Response
    {
        return self::private(new Response($this->twig->render('@PhilEditorialCalendar/'.$template.'.html.twig', [
            'layout' => $this->layout,
            'csrf_token' => $this->csrf->getToken(self::CSRF)->getValue(),
            'refusal' => $refused instanceof InputRefused ? ['key' => $refused->refusal->translationKey(), 'parameters' => $refused->parameters, 'stale' => Refusal::Stale === $refused->refusal] : null,
            ...$context,
        ]), $refused instanceof InputRefused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function redirect(string $route, array $parameters = []): Response
    {
        return self::private(new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function absolute(string $route, array $parameters): string
    {
        return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * No cache keeps it, no search engine lists it, no other site learns its address.
     */
    public static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
