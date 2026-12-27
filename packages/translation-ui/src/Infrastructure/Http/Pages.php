<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationBundle\Infrastructure\Http\SameOriginGuard;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * What every page of the package does alike: find what its address names, check the right of the person, draw the
 * template, and refuse a form sent from another site.
 */
final readonly class Pages
{
    public function __construct(
        public SiteDocuments $documents,
        public SiteLanguages $languages,
        private TranslationPolicy $policy,
        private SameOriginGuard $guard,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout,
    ) {
    }

    public function language(string $language): LanguageTag
    {
        return $this->languages->find($language) ?? throw new NotFoundHttpException('The site is not translated into this language.');
    }

    /**
     * @throws AccessDeniedException when the person may not translate the content into that language
     */
    public function document(string $reference, LanguageTag $language): SiteDocument
    {
        // Asked first, so that the answer does not say which contents exist.
        if (!$this->policy->canTranslate($reference, $language)) {
            throw new AccessDeniedException('This user may not translate the content into this language.');
        }

        $document = $this->documents->get($reference);

        return $document instanceof SiteDocument && $document->isTranslatedInto($language) ? $document : throw new NotFoundHttpException('There is no such content to translate into this language.');
    }

    public function canTranslate(string $reference, LanguageTag $language): bool
    {
        return $this->policy->canTranslate($reference, $language);
    }

    public function canReview(string $reference, LanguageTag $language): bool
    {
        return $this->policy->canReview($reference, $language);
    }

    public function assertSentFromHere(Request $request): void
    {
        $this->guard->assert($request);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(Request $request, string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        $response = new Response($this->twig->render('@PhilTranslationUi/'.$template, [
            ...$context,
            'layout' => $this->layout,
            'languages' => $this->languages->all,
            'names' => new LanguageNames($request->getLocale()),
            'token' => $this->guard->cookieName(),
        ]), $status);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function redirect(string $route, array $parameters, string $fragment = ''): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, '' === $fragment ? $parameters : [...$parameters, '_fragment' => $fragment]), Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function url(string $route, array $parameters): string
    {
        return $this->urls->generate($route, $parameters);
    }
}
