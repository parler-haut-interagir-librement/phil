<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Renders the storefront's templates, each under `@PhilCommerceStorefront/`, which an application overrides in
 * `templates/bundles/PhilCommerceStorefrontBundle/`, with the CSRF token of the forms and the layout they extend.
 */
final readonly class Pages
{
    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private StorefrontGuard $guard,
        private string $layout = '@PhilCommerceStorefront/layout.html.twig',
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render('@PhilCommerceStorefront/'.$template, [
            'storefront_layout' => $this->layout,
            'csrf_token' => $this->guard->token(),
            ...$context,
        ]), $status);
    }

    /**
     * A 303 to a route of the storefront, so that a reload after a form repeats a GET, never the POST.
     *
     * @param array<string, string> $parameters
     */
    public function redirect(string $route, array $parameters = []): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<string, string> $parameters
     */
    public function url(string $route, array $parameters = [], bool $absolute = false): string
    {
        return $this->urls->generate($route, $parameters, $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /**
     * A page that says a form was refused — a stale page, a token that no longer checks —, with a link back.
     */
    public function refused(string $message, string $backRoute, int $status = Response::HTTP_FORBIDDEN): Response
    {
        return $this->render('refused.html.twig', ['message' => $message, 'back' => $this->url($backRoute)], $status);
    }
}
