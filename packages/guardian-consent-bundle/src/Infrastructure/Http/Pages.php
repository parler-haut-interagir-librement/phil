<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The bundle's pages rendered inside the layout they extend: the bundle's own, a whole HTML page, unless
 * `phil_guardian_consent.layout` names the application's, which defines the blocks `title` and `content`.
 */
final readonly class Pages
{
    public const string DEFAULT_LAYOUT = '@PhilGuardianConsent/layout.html.twig';

    public function __construct(
        private Environment $twig,
        private string $layout = self::DEFAULT_LAYOUT,
        private ?string $noticeUrl = null,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        return new Response($this->twig->render('@PhilGuardianConsent/'.$template.'.html.twig', ['guardian_consent_layout' => $this->layout, 'notice_url' => $this->noticeUrl, ...$context]), $status);
    }

    /**
     * A page reached by a confirmation link, whose address holds the token: kept out of every cache, of the address a
     * followed link sends, and of the search engines.
     *
     * @param array<string, mixed> $context
     */
    public function renderSealed(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        $response = $this->render($template, $context, $status);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
