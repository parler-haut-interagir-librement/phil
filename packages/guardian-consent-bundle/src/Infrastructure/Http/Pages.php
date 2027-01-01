<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The bundle's pages rendered inside the layout they extend: the bundle's own, a whole HTML page, unless
 * `phil_guardian_consent.layout` names the application's, which defines the blocks `title` and `content`.
 *
 * A page that names a version of the text links to that version: `{version}` in the address of the text stands for it.
 * Without it, the address is that of the current text, and a former version gets no link.
 */
final readonly class Pages
{
    private const string VERSION = '{version}';

    public const string DEFAULT_LAYOUT = '@PhilGuardianConsent/layout.html.twig';

    public function __construct(
        private Environment $twig,
        private string $layout = self::DEFAULT_LAYOUT,
        private ?string $noticeUrl = null,
        private ?string $noticeVersion = null,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context = [], int $status = Response::HTTP_OK): Response
    {
        $notice = $context['notice'] ?? null;
        $version = \is_string($notice) ? $notice : $this->noticeVersion;
        $isVersioned = str_contains($this->noticeUrl ?? '', self::VERSION);
        $isFormer = !$isVersioned && null !== $this->noticeVersion && $version !== $this->noticeVersion;

        return new Response($this->twig->render('@PhilGuardianConsent/'.$template.'.html.twig', [
            'guardian_consent_layout' => $this->layout,
            'notice_url' => null === $this->noticeUrl || $isFormer ? null : str_replace(self::VERSION, rawurlencode($version ?? ''), $this->noticeUrl),
            'notice_former' => $isFormer,
            ...$context,
        ]), $status);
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
