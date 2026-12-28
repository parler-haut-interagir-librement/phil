<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Twig;

use Phil\LocaleBundle\Application\LocaleLink;
use Phil\LocaleBundle\Application\LocaleLinks;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Infrastructure\Http\ChooseLocaleController;
use Phil\LocaleBundle\Infrastructure\Http\LocaleListener;
use Phil\LocaleDimensions\Locale;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * The language of the page in a template, and the switcher that changes it.
 */
final readonly class LocaleExtension
{
    public const string TEMPLATE = '@PhilLocale/switcher.html.twig';

    public const string OFFER = '@PhilLocale/offer.html.twig';

    public const string ALTERNATES = '@PhilLocale/alternates.html.twig';

    private const array FIELDS = ['locale' => ChooseLocaleController::LOCALE, 'target' => ChooseLocaleController::TARGET];

    public function __construct(
        private SiteLocales $locales,
        private LocaleLinks $links,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * The tag of the language being read, `fr-CA`, for the `lang` attribute of the page.
     */
    #[AsTwigFunction('phil_language_tag')]
    public function languageTag(): string
    {
        $request = $this->requests->getCurrentRequest();
        $locale = $request instanceof Request ? Locale::tryFromString($request->getLocale()) : null;

        return ($locale ?? $this->locales->default->locale)->toLanguageTag();
    }

    /**
     * The locale of the dates and numbers, `fr_CA` on a page translated into `fr`, for the `locale` argument of a
     * filter.
     */
    #[AsTwigFunction('phil_formatting_locale')]
    public function formattingLocale(): string
    {
        $request = $this->requests->getCurrentRequest();
        $resolved = $request instanceof Request ? LocaleListener::resolved($request) : null;

        return ($resolved->formatting ?? $this->locales->default->formats[0])->value;
    }

    /**
     * @return list<LocaleLink>
     */
    #[AsTwigFunction('phil_locale_links')]
    public function links(): array
    {
        // The page, not the fragment that may be drawing the switcher.
        $request = $this->requests->getMainRequest();

        return $request instanceof Request ? $this->links->of($request) : [];
    }

    /**
     * The languages of the page: a link where the language has an address, a button that posts the choice where it has
     * none. Nothing when the page has one language.
     *
     * @param bool $remember whether to post every choice, so that it is kept even when the address says the language
     */
    #[AsTwigFunction('phil_locale_switcher', needsEnvironment: true, isSafe: ['html'])]
    public function switcher(Environment $twig, bool $remember = false): string
    {
        $request = $this->requests->getMainRequest();
        $links = $this->links();

        if (!$request instanceof Request || \count($links) < 2) {
            return '';
        }

        $posts = $remember || array_any($links, static fn (LocaleLink $link): bool => null === $link->url && !$link->isCurrent);

        return $twig->render(self::TEMPLATE, [
            'links' => $links,
            'remember' => $remember,
            'action' => $posts ? $this->urls->generate(ChooseLocaleController::ROUTE) : null,
            'current' => $this->links->current($request),
            'fields' => self::FIELDS,
        ]);
    }

    /**
     * The choice of a language, said in each of them, for a visitor whose browser, account or address asked for none the
     * site serves; nothing for the others. The language chosen is kept, and the choice is not offered again.
     */
    #[AsTwigFunction('phil_locale_offer', needsEnvironment: true, isSafe: ['html'])]
    public function offer(Environment $twig): string
    {
        $request = $this->requests->getMainRequest();
        $links = $this->links();

        if (!$request instanceof Request || true !== LocaleListener::resolved($request)?->isUnserved || \count($links) < 2) {
            return '';
        }

        return $twig->render(self::OFFER, [
            'links' => $links,
            'sentences' => $this->sentences($links),
            'action' => $this->urls->generate(ChooseLocaleController::ROUTE),
            'current' => $this->links->current($request),
            'fields' => self::FIELDS,
        ]);
    }

    /**
     * The `<link rel="alternate" hreflang>` of the page, for its `<head>`.
     *
     * @param list<string> $query the parameters of the query that make a page of its own, such as `page`
     */
    #[AsTwigFunction('phil_locale_alternates', needsEnvironment: true, isSafe: ['html'])]
    public function alternates(Environment $twig, array $query = []): string
    {
        $request = $this->requests->getMainRequest();
        $alternates = $request instanceof Request ? $this->links->alternates($request, $query) : [];

        return [] === $alternates ? '' : $twig->render(self::ALTERNATES, ['alternates' => $alternates]);
    }

    /**
     * The sentence of the offer in each language it is translated into: one that fell back to another language would be
     * announced, and read aloud, as what it is not.
     *
     * @param list<LocaleLink> $links
     *
     * @return array<string, string>
     */
    private function sentences(array $links): array
    {
        $sentences = [];

        foreach ($links as $link) {
            if ($this->isOfferTranslatedInto($link->locale)) {
                $sentences[$link->locale->value] = $this->translator->trans('offer.text', [], 'phil_locale', $link->locale->value);
            }
        }

        return $sentences;
    }

    private function isOfferTranslatedInto(Locale $locale): bool
    {
        $catalogue = $this->translator instanceof TranslatorBagInterface ? $this->translator->getCatalogue($locale->value) : null;

        while ($catalogue instanceof MessageCatalogueInterface && !$catalogue->defines('offer.text', 'phil_locale')) {
            $catalogue = $catalogue->getFallbackCatalogue();
        }

        return $catalogue instanceof MessageCatalogueInterface && true === Locale::tryFromString($catalogue->getLocale())?->sharesLanguageWith($locale);
    }
}
