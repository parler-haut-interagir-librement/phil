<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Phil\DigitalDownloadsBundle\Infrastructure\Routing\PublicOrigin;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Renders the bundle's templates, each under `@PhilDigitalDownloads/`, which an application overrides in
 * `templates/bundles/PhilDigitalDownloadsBundle/`, with the CSRF token of the forms and the layout they extend.
 *
 * Every page is private: it names an address, a purchase or a secret link. None is stored by a cache or indexed, and
 * none sends its address, which may hold a secret, to another site.
 */
final readonly class Pages
{
    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private DownloadsGuard $guard,
        private string $layout = '@PhilDigitalDownloads/layout.html.twig',
        private ?PublicOrigin $origin = null,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        return self::private(new Response($this->twig->render('@PhilDigitalDownloads/'.$template, [
            'downloads_layout' => $this->layout,
            'csrf_token' => $this->guard->token(),
            ...$context,
        ]), $status));
    }

    /**
     * A 303 to a route of the bundle, so that a reload after a form repeats a GET, never the POST.
     *
     * @param array<string, string> $parameters
     */
    public function redirect(string $route, array $parameters = []): RedirectResponse
    {
        return self::private(new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER));
    }

    /**
     * The absolute URL of a link an email carries, on the canonical address of the site.
     *
     * @param array<string, string> $parameters
     */
    public function emailedUrl(string $route, array $parameters): string
    {
        return ($this->origin ?? new PublicOrigin($this->urls))->url($route, $parameters);
    }

    /**
     * @param array<string, string> $parameters
     */
    public function absoluteUrl(string $route, array $parameters = []): string
    {
        return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * @template T of Response
     *
     * @param T $response
     *
     * @return T
     */
    public static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
