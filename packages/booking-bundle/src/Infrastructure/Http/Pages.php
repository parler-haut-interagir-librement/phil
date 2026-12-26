<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Renders the pages with the headers each of them needs: only the sites named may frame them, the addresses that open
 * an appointment go to no other site, and nothing is cached or indexed.
 *
 * `same-origin` keeps the address from other sites as `no-referrer` does, but lets the browser name the origin of the
 * form it sends, which the stateless CSRF check reads.
 */
final readonly class Pages
{
    private string $ancestors;

    /**
     * @param list<string> $origins the sites that may frame the pages
     */
    public function __construct(
        private Environment $twig,
        private string $layout,
        array $origins = [],
    ) {
        $this->ancestors = implode(' ', ["frame-ancestors 'self'", ...$origins]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        return $this->guarded(new Response($this->twig->render('@PhilBooking/'.$template.'.html.twig', ['layout' => $this->layout, ...$context]), $status));
    }

    public function redirect(string $url): Response
    {
        return $this->guarded(new RedirectResponse($url, Response::HTTP_SEE_OTHER));
    }

    /**
     * @template T of Response
     *
     * @param T $response
     *
     * @return T
     */
    public function guarded(Response $response): Response
    {
        $response->headers->set('Content-Security-Policy', $this->ancestors);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
