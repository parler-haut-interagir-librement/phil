<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional\App;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\PageTranslations;
use Phil\TranslationUi\Application\TextMarks;
use Phil\Ujo\Ujo;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The public pages of the application.
 */
final readonly class SiteController
{
    public function __construct(
        private Environment $twig,
        private TranslatorInterface $translator,
        private Ujo $ujo,
        private ?PageTranslations $translations = null,
    ) {
    }

    public function page(string $_locale): Response
    {
        $source = ArticleDocuments::first();

        return new Response($this->twig->render('site.html.twig', ['article' => $this->ujo->toHtml($this->translations?->translated('article:1', $source, LanguageTag::fromLocale($_locale)) ?? $source)]))->setPublic()->setMaxAge(60);
    }

    /**
     * A page with a fragment kept by the `cache` tag of Twig, under the key asked for.
     */
    public function fragment(string $key): Response
    {
        return new Response($this->twig->render('fragment.html.twig', ['key' => $key]));
    }

    /**
     * What a cache of the application kept from the page of a translator.
     */
    public function cached(): Response
    {
        return new Response('<p>'.TextMarks::wrap(1, 'Bonjour').'</p>');
    }

    /**
     * A file longer than one buffer, whose texts are translated while it is sent.
     */
    public function export(string $type): StreamedResponse
    {
        return new StreamedResponse(function (): void {
            foreach (range(1, 2000) as $line) {
                echo $line.';'.$this->translator->trans('hello')."\n";
            }
        }, headers: ['Content-Type' => 'csv' === $type ? 'text/csv' : 'application/zip']);
    }

    public function sent(): JsonResponse
    {
        return new JsonResponse(['message' => $this->translator->trans('hello')]);
    }
}
